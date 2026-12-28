<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\EngineerHandover;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Services\BranchStockService;
use App\Services\SparePartWorkflowService;
use App\Services\Warehouse\Serials;
use App\Services\Warehouse\StockFigures;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use App\Support\RequestText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Spare parts engineers ask for: the warehouse approves or rejects, then issues the exact units. */
class PartRequestController extends Controller
{
    use Listing;

    public const STATES = ['pending' => ['Pending', 'warning'], 'approved' => ['Approved, pending issue', 'info'], 'issued' => ['Issued', 'success'], 'used' => ['Used / installed', 'secondary'], 'rejected' => ['Rejected', 'danger'], 'cancelled' => ['Cancelled', 'secondary']];

    private const REJECTED = ['admin_rejected', 'warehouse_rejected', 'customer_rejected', 'ap_rejected', 'rejected'];

    /** Where the request stands for the warehouse. */
    public static function state(Part $p): string
    {
        return match (true) {
            in_array($p->status, self::REJECTED, true) => 'rejected',
            $p->status === 'cancelled' => 'cancelled',
            $p->status === 'used' || $p->used_at => 'used',
            (bool) $p->issued_at || in_array($p->status, ['picked', 'in_transit', 'delivered'], true) => 'issued',
            (bool) $p->warehouse_approved_at => 'approved',
            default => 'pending',
        };
    }

    public static function inState($q, string $state)
    {
        $given = fn ($w) => $w->whereNotNull('issued_at')->orWhereIn('status', ['picked', 'in_transit', 'delivered']);
        $live = fn ($w) => $w->whereNotIn('status', [...self::REJECTED, 'cancelled', 'used'])->whereNull('used_at');

        return match ($state) {
            'rejected' => $q->whereIn('status', self::REJECTED),
            'cancelled' => $q->where('status', 'cancelled'),
            'used' => $q->whereNotIn('status', [...self::REJECTED, 'cancelled'])->where(fn ($w) => $w->where('status', 'used')->orWhereNotNull('used_at')),
            'issued' => $q->where($live)->where($given),
            'approved' => $q->where($live)->whereNot($given)->whereNotNull('warehouse_approved_at'),
            default => $q->where($live)->whereNot($given)->whereNull('warehouse_approved_at'),
        };
    }

    public function index(Request $request)
    {
        RequestText::clean($request);
        $like = self::like($request);
        $tab = isset(self::STATES[$request->input('tab')]) ? $request->input('tab') : ($request->input('tab') === 'all' ? 'all' : 'pending');
        $tabs = collect(self::STATES)->map(fn ($s, $k) => [$s[0].' ('.self::inState(Part::query(), $k)->count().')', route('spare-parts.index', ['tab' => $k]), $tab === $k])->values()->push(['All', route('spare-parts.index', ['tab' => 'all']), $tab === 'all'])->all();

        return $this->listing($request, [
            'title' => 'Spare Parts Requests', 'subtitle' => 'Requests from the engineer app. Approving does not change stock; the units leave when the engineer confirms the handover.', 'export' => 'spare-parts-requests', 'tabs' => $tabs,
            'rows' => Part::with(['engineer', 'product', 'serviceRequest.customer'])->when($tab !== 'all', fn ($q) => self::inState($q, $tab))
                ->when($request->integer('engineer_id'), fn ($q, $v) => $q->where('engineer_id', $v))->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->whereHas('product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))->orWhereHas('serviceRequest', fn ($s) => $s->where('request_id', 'like', $like))))->latest('id'),
            'filters' => ['q' => ['Search', 'text', 'Service request, product or SKU'], 'engineer_id' => ['Engineer', 'select', self::engineers()], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => ['Request ID' => fn ($p) => self::link(route('spare-parts.view', $p->id), '#'.$p->id), 'Request Date' => fn ($p) => self::date($p->created_at), 'Engineer' => fn ($p) => self::person($p->engineer), 'Service Request' => fn ($p) => $p->serviceRequest?->request_id ?? 'Stock to carry', 'Customer' => fn ($p) => self::person($p->serviceRequest?->customer),
                'Product' => fn ($p) => $p->product?->product_name ?? '—', 'Quantity' => fn ($p) => $p->requested_quantity, 'Required by' => fn ($p) => self::date($p->required_date), 'Status' => fn ($p) => self::badge(self::STATES, self::state($p))],
            'actions' => fn ($p) => [['View', route('spare-parts.view', $p->id)]],
        ]);
    }

    public function show($id)
    {
        $part = Part::with(['engineer', 'assignedEngineer', 'product', 'serviceRequest.customer', 'serviceRequestProduct', 'issuedBy'])->findOrFail($id);
        $state = self::state($part);
        $product = $part->product;
        $handover = EngineerHandover::where('request_part_id', $part->id)->latest('id')->first();
        $open = $handover && in_array($handover->status, EngineerHandover::OPEN, true);
        $rows = $product ? StockController::rows($product->id) : collect();
        $home = $part->warehouse_id ?? $product?->warehouse_id ?? BranchStockService::defaultWarehouseId();
        $waiting = match (true) {
            $state !== 'approved' || $open || ! $part->needsIssuance() => null,
            ! $part->customer_approved_at => 'Approved by the warehouse. The part can be issued once the customer has approved the quotation (CRM, Spare Parts Request).',
            $part->payment_status === 'pending' => 'Approved. The customer\'s payment must be confirmed in the CRM before the part is issued.',
            default => null,
        };
        $forms = [];
        if ($state === 'pending' && $product && PanelPermission::allowsRoute('spare-parts.decide')) {
            $forms[] = ['title' => 'Approve', 'action' => route('spare-parts.decide', $part->id), 'submit' => 'Approve', 'color' => 'success', 'text' => 'The units are reserved. Stock does not go down yet.', 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'approve'], 'warehouse_id' => ['label' => 'Issue from warehouse', 'type' => 'select', 'options' => self::warehouses(), 'value' => $home, 'required' => true]]];
        }
        if (in_array($state, ['pending', 'approved'], true) && ! $open && PanelPermission::allowsRoute('spare-parts.decide')) {
            $forms[] = ['title' => 'Reject', 'action' => route('spare-parts.decide', $part->id), 'submit' => 'Reject', 'color' => 'outline-danger', 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'reject'], 'reason' => ['label' => 'Rejection reason', 'type' => 'textarea', 'required' => true, 'max' => 500]]];
        }
        if ($state === 'approved' && ! $open && ! $waiting && $part->needsIssuance() && PanelPermission::allowsRoute('spare-parts.prepare')) {
            array_unshift($forms, ['title' => 'Issue stock', 'action' => route('spare-parts.prepare', $part->id), 'submit' => 'Generate handover OTP', 'text' => 'Choose the exact units. The engineer gets an OTP; stock goes down when the handover is confirmed.', 'fields' => ['warehouse_id' => ['label' => 'Issuing warehouse', 'type' => 'select', 'options' => self::warehouses(), 'value' => $home, 'required' => true]]
                + ($product->isSerialized() ? ['serials' => ['label' => "Serial numbers ({$part->requested_quantity})", 'type' => 'serials', 'product' => $product->id, 'required' => true]] : [])]);
        }

        return view('warehouse.module.show', [
            'heading' => "Spare parts request #{$part->id}", 'status' => self::badge(self::STATES, $state), 'back' => route('spare-parts.index'), 'notice' => $waiting, 'forms' => $forms,
            'links' => [$handover && $handover->status !== 'cancelled' && PanelPermission::allowsRoute('engineer-stock.handover') ? ['Handover '.$handover->handover_number, route('engineer-stock.handover', $handover->id)] : null,
                ! $part->needsIssuance() && ! $part->request_id && in_array($state, ['pending', 'approved'], true) && ! $open && PanelPermission::allowsRoute('engineer-stock.create') ? ['Issue Stock', route('engineer-stock.create', ['request' => $part->id])] : null,
                PanelPermission::allowsRoute('spare-parts-requests.view') ? ['Quotation and payment (CRM)', route('spare-parts-requests.view', $part->id)] : null],
            'facts' => ['Engineer' => self::person($part->engineer), 'Service Request' => $part->serviceRequest?->request_id ?? 'None, stock to carry', 'Customer' => $part->serviceRequest ? self::person($part->serviceRequest->customer) : null, 'For device' => $part->serviceRequestProduct?->name, 'Requested Product' => $product ? "{$product->product_name} ({$product->sku})" : 'Not in the catalogue', 'Quantity' => $part->requested_quantity,
                'Type' => $part->needsIssuance() ? 'Part from the warehouse' : ($part->request_id ? 'From the engineer\'s own stock, nothing to issue' : 'Stock to carry'), 'Request Date' => self::date($part->created_at, 'd M Y, h:i A'), 'Required Date' => $part->required_date ? self::date($part->required_date) : null, 'Request Reason' => $part->justification ?: $part->reason, 'Rejection Reason' => $part->rejection_reason, 'Case status' => ucfirst(str_replace('_', ' ', $part->status)),
                'Warehouse approved' => $part->warehouse_approved_at ? self::date($part->warehouse_approved_at, 'd M Y, h:i A') : null, 'Issued' => $part->issued_at ? self::date($part->issued_at, 'd M Y, h:i A').' by '.self::person($part->issuedBy) : null, 'Issued serial numbers' => collect($part->issued_serials)->pluck('serial')->implode(', ')],
            'files' => collect($part->request_photos)->values()->map(fn ($p, $i) => ['Photo '.($i + 1), asset('storage/'.$p)])->all(),
            'tables' => $product ? [['Available stock', ['Warehouse', 'Total', 'Reserved', 'Available'], $rows->where('physical', '>', 0)->map(fn ($r) => [$r['warehouse']?->name, $r['physical'], $r['reserved'], $r['available']])]] : [],
        ]);
    }

    public function decide(Request $request, $id)
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'warehouse_id' => 'nullable|required_if:decision,approve|exists:warehouses,id', 'reason' => 'nullable|string|max:500|required_if:decision,reject'], ['reason.required_if' => 'Give a reason for rejecting the request.']);

        return $this->step(fn () => self::settle(Part::findOrFail($id), $d['decision'] === 'approve', (int) ($d['warehouse_id'] ?? 0) ?: null, $d['reason'] ?? null), $d['decision'] === 'approve' ? 'Approved, pending issue. Stock is not changed yet.' : 'Request rejected.');
    }

    /** The warehouse decision. Also used by the CRM page. */
    public static function settle(Part $part, bool $approve, ?int $warehouseId, ?string $reason): void
    {
        DB::transaction(function () use ($part, $approve, $warehouseId, $reason) {
            $part = Part::with('product')->whereKey($part->id)->lockForUpdate()->firstOrFail();
            $fail = fn (string $m) => throw ValidationException::withMessages(['decision' => $m]);
            $state = self::state($part);
            if (! in_array($state, $approve ? ['pending'] : ['pending', 'approved'], true)) {
                $fail('This request is already '.mb_strtolower(self::STATES[$state][0]).'.');
            }
            if (EngineerHandover::where('request_part_id', $part->id)->whereIn('status', EngineerHandover::OPEN)->exists()) {
                $fail('A handover is open for this request. Cancel it first.');
            }
            if (! $approve) {
                $part->update(['status' => 'warehouse_rejected', 'warehouse_rejected_at' => now(), 'warehouse_approved_at' => null, 'rejection_reason' => $reason]);

                return;
            }
            $warehouseId ??= $part->warehouse_id ?? $part->product?->warehouse_id ?? BranchStockService::defaultWarehouseId();
            // Parts on a case that the engineer already carries take nothing from the warehouse.
            if ($part->product && ($part->needsIssuance() || ! $part->request_id) && ($free = StockFigures::available($part->part_id, $warehouseId, ['part' => $part->id])) < $part->requested_quantity) {
                $fail("Not enough stock for {$part->product->product_name}: {$free} available in this warehouse, {$part->requested_quantity} requested.");
            }
            $part->update(['status' => 'warehouse_approved', 'warehouse_approved_at' => now(), 'warehouse_id' => $warehouseId]);
        });
    }

    /** Units are chosen and set aside; the engineer gets the OTP. */
    public function prepare(Request $request, $id, SparePartWorkflowService $service)
    {
        $d = $request->validate(['warehouse_id' => 'required|exists:warehouses,id', 'serials' => 'nullable|string|max:50000']);

        return $this->step(function () use ($d, $id, $service) {
            $service->issue(Part::findOrFail($id), Serials::parse($d['serials'] ?? null), auth('staff_web')->id(), (int) $d['warehouse_id']);

            return EngineerHandover::where('request_part_id', $id)->latest('id')->firstOrFail();
        }, 'Units set aside. The engineer has received an OTP.', fn ($h) => PanelPermission::allowsRoute('engineer-stock.handover') ? route('engineer-stock.handover', $h->id) : route('spare-parts.view', $id));
    }
}
