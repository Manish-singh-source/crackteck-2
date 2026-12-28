<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\EngineerHandover;
use App\Models\EngineerStock;
use App\Models\EngineerStockLog;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Services\BranchStockService;
use App\Services\Warehouse\EngineerStockService;
use App\Services\Warehouse\Handovers;
use App\Services\Warehouse\Otp;
use App\Services\Warehouse\Serials;
use App\Support\PanelPermission;
use Illuminate\Http\Request;

/** Stock issued to field engineers: issue, consumption, returns. */
class EngineerStockController extends Controller
{
    use Listing;

    public const TYPES = ['issue' => 'Issued', 'consume' => 'Consumed', 'return' => 'Returned', 'transfer' => 'Transferred'];

    public function __construct(private EngineerStockService $service, private Handovers $handovers) {}

    /** Requests from engineers for stock to carry (made in the engineer app). */
    public static function requests()
    {
        return Part::where('request_type', 'stock_in_hand')->whereNull('request_id')->whereNull('issued_at')->whereIn('status', ['pending', 'admin_approved', 'warehouse_approved']);
    }

    private function tabs(string $on): array
    {
        return [['Engineer Stock', route('engineer-stock.index'), $on === 'index'], ['Handovers ('.EngineerHandover::whereIn('status', EngineerHandover::OPEN)->count().')', route('engineer-stock.handovers'), $on === 'handovers'], ['Requests ('.self::requests()->count().')', route('engineer-stock.requests'), $on === 'requests'],
            ['Returns to verify ('.EngineerStockLog::where('type', 'return')->where('status', 'pending')->count().')', route('engineer-stock.returns'), $on === 'returns']];
    }

    private const TITLE = ['title' => 'Engineer Stock', 'subtitle' => 'Products and spare parts issued to field engineers.'];

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $like = self::like($request);
        $held = (int) EngineerStock::selectRaw('SUM('.EngineerStock::HELD_SQL.') n')->value('n');

        return $this->listing($request, self::TITLE + [
            'tabs' => $this->tabs('index'), 'export' => 'engineer-stock',
            'cards' => [['Total Items Issued', (int) EngineerStock::sum('issued_quantity')], ['Available with Engineers', $held, 'info', route('engineer-stock.index', ['show' => 'held'])], ['Used / Installed', (int) EngineerStock::sum('consumed_quantity'), 'success'], ['Returned', (int) EngineerStock::sum('returned_quantity')], ['Pending Return', (int) EngineerStockLog::where('type', 'return')->where('status', 'pending')->sum('quantity'), 'warning', route('engineer-stock.returns')]], 'buttons' => [['Issue Stock', route('engineer-stock.create'), 'engineer-stock.create']],
            'rows' => EngineerStock::with(['engineer', 'product', 'requestPart.serviceRequest', 'serials'])->when($request->integer('engineer_id'), fn ($q, $v) => $q->where('engineer_id', $v))->when($request->input('show') === 'held', fn ($q) => $q->holding())
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('issue_number', 'like', $like)->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))))->latest('id'),
            'filters' => ['engineer_id' => ['Engineer', 'select', self::engineers()], 'q' => ['Search', 'text', 'Product, SKU or issue number'], 'show' => ['Show', 'select', ['held' => 'Still with the engineer']]],
            'columns' => [
                'Issue No.' => fn ($s) => self::link(route('engineer-stock.show', $s->id), $s->issue_number), 'Engineer Name' => fn ($s) => self::person($s->engineer), 'Product Name' => fn ($s) => $s->product?->product_name, 'SKU' => fn ($s) => $s->product?->sku, 'Service Request' => fn ($s) => $s->requestPart?->serviceRequest?->request_id ?? '—',
                'Serial numbers held' => fn ($s) => $s->serials->map->final_serial->implode(', ') ?: '—', 'Issued Quantity' => fn ($s) => $s->issued_quantity, 'Consumed Quantity' => fn ($s) => $s->consumed_quantity, 'Available Quantity' => fn ($s) => $s->held(), 'Return Quantity' => fn ($s) => $s->returned_quantity, 'Last Updated' => fn ($s) => self::date($s->updated_at, 'd M Y, h:i A'),
            ],
            'actions' => fn ($s) => [['Open', route('engineer-stock.show', $s->id)]],
        ]);
    }

    public function requestList(Request $request)
    {
        return $this->listing($request, self::TITLE + [
            'tabs' => $this->tabs('requests'), 'rows' => self::requests()->with(['engineer', 'product'])->latest('id'),
            'columns' => ['Request' => fn ($r) => '#'.$r->id, 'Date' => fn ($r) => self::date($r->created_at), 'Engineer' => fn ($r) => self::person($r->engineer), 'Product' => fn ($r) => $r->product?->product_name, 'Quantity' => fn ($r) => $r->requested_quantity, 'Stock (all warehouses)' => fn ($r) => $r->product?->stock_quantity],
            'actions' => fn ($r) => [PanelPermission::allowsRoute('engineer-stock.create') ? ['Issue / decline', route('engineer-stock.create', ['request' => $r->id])] : null],
            'note' => 'Stock the engineer asked to carry. Parts for a service request are issued from Spare Parts Request, after the customer approves.',
        ]);
    }

    public function create(Request $request)
    {
        $part = $request->integer('request') ? self::requests()->with(['engineer', 'product'])->findOrFail($request->integer('request')) : null;
        $fields = [
            'engineer_id' => ['label' => 'Engineer Name', 'type' => 'select', 'options' => self::engineers(), 'value' => $part?->engineer_id, 'required' => true, 'col' => 'col-12'],
            'product_id' => ['label' => 'Product', 'type' => 'select', 'options' => self::products(), 'value' => $part?->part_id, 'required' => true, 'col' => 'col-12'],
            'warehouse_id' => ['label' => 'From Warehouse', 'type' => 'select', 'options' => self::warehouses(), 'value' => $part?->product?->warehouse_id ?? BranchStockService::defaultWarehouseId(), 'required' => true, 'col' => 'col-md-6'],
            'quantity' => ['label' => 'Quantity', 'type' => 'number', 'min' => 1, 'max' => $part?->requested_quantity ?? 10000, 'value' => $part?->requested_quantity, 'required' => true, 'col' => 'col-md-3'],
            'issue_date' => ['label' => 'Issue Date', 'type' => 'date', 'value' => now(), 'max' => now()->toDateString(), 'required' => true, 'col' => 'col-md-3'],
            'serials' => ['label' => 'Serial numbers (serialized products)', 'type' => 'serials', 'product' => $part?->part_id, 'hint' => 'One per unit.', 'col' => 'col-md-6'],
            'remarks' => ['label' => 'Remarks', 'type' => 'textarea', 'rows' => 3, 'col' => 'col-md-6'],
        ];
        if (! $part) {
            return view('warehouse.module.form', ['title' => 'Issue Stock to Engineer', 'subtitle' => 'The units are set aside and the engineer gets an OTP. Stock moves to the engineer when the handover is confirmed.', 'back' => route('engineer-stock.index'), 'action' => route('engineer-stock.store'), 'submit' => 'Generate Handover OTP', 'fields' => $fields]);
        }
        unset($fields['engineer_id'], $fields['product_id']);

        return view('warehouse.module.show', [
            'heading' => "Engineer stock request #{$part->id}", 'back' => route('engineer-stock.requests'),
            'facts' => ['Engineer' => self::person($part->engineer), 'Product' => $part->product ? "{$part->product->product_name} ({$part->product->sku})" : null, 'Requested Quantity' => $part->requested_quantity, 'Requested on' => self::date($part->created_at), 'Type' => $part->product ? Product::TYPES[$part->product->product_type] : null],
            'tables' => [['Stock by warehouse', ['Warehouse', 'Available'], StockController::rows((int) $part->part_id)->where('physical', '>', 0)->map(fn ($r) => [$r['warehouse']?->name, $r['available']])]],
            'forms' => [
                ['title' => 'Issue stock', 'action' => route('engineer-stock.store'), 'submit' => 'Generate Handover OTP', 'fields' => ['request' => ['type' => 'hidden', 'value' => $part->id], 'engineer_id' => ['type' => 'hidden', 'value' => $part->engineer_id], 'product_id' => ['type' => 'hidden', 'value' => $part->part_id]] + $fields],
                ['title' => 'Decline request', 'action' => route('engineer-stock.decline', $part->id), 'submit' => 'Decline', 'color' => 'outline-danger', 'fields' => ['reason' => ['label' => 'Reason', 'required' => true]]],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['engineer_id' => ['required', \Illuminate\Validation\Rule::exists('staff', 'id')->where('staff_role', 'engineer')->where('status', 'active')], 'product_id' => 'required|exists:products,id', 'warehouse_id' => 'required|exists:warehouses,id', 'quantity' => 'required|integer|min:1|max:10000', 'issue_date' => 'required|date|before_or_equal:today', 'serials' => 'nullable|string|max:50000', 'remarks' => 'nullable|string|max:1000', 'request' => 'nullable|integer']);
        $part = ! empty($d['request']) ? self::requests()->findOrFail($d['request']) : null;

        return $this->step(fn () => $this->handovers->prepare((int) $d['engineer_id'], Product::findOrFail($d['product_id']), (int) $d['warehouse_id'], (int) $d['quantity'], Serials::parse($d['serials'] ?? null), ['issue_date' => $d['issue_date'], 'remarks' => $d['remarks'] ?? null], $part),
            fn ($h) => "{$h->handover_number}: units set aside. The engineer has received an OTP.", fn ($h) => route('engineer-stock.handover', $h->id));
    }

    public function handoverList(Request $request)
    {
        $status = $request->input('status') ?: 'open';

        return $this->listing($request, self::TITLE + [
            'tabs' => $this->tabs('handovers'), 'export' => 'engineer-handovers', 'buttons' => [['Issue Stock', route('engineer-stock.create'), 'engineer-stock.create']],
            'rows' => EngineerHandover::with(['engineer', 'product', 'warehouse', 'requestPart.serviceRequest'])->when($status === 'open', fn ($q) => $q->whereIn('status', EngineerHandover::OPEN))->when(isset(EngineerHandover::STATUSES[$status]), fn ($q) => $q->where('status', $status))->latest('id'),
            'filters' => ['status' => ['Status', 'select', ['open' => 'Open'] + array_map(fn ($s) => $s[0], EngineerHandover::STATUSES)]],
            'columns' => ['Handover' => fn ($h) => self::link(route('engineer-stock.handover', $h->id), $h->handover_number), 'Date' => fn ($h) => self::date($h->issue_date), 'Engineer' => fn ($h) => self::person($h->engineer), 'Product' => fn ($h) => $h->product?->product_name, 'Quantity' => fn ($h) => $h->quantity, 'Warehouse' => fn ($h) => $h->warehouse?->name, 'Service Request' => fn ($h) => $h->requestPart?->serviceRequest?->request_id ?? '—', 'Status' => fn ($h) => self::badge(EngineerHandover::STATUSES, $h->status)],
            'actions' => fn ($h) => [['Open', route('engineer-stock.handover', $h->id)]],
        ]);
    }

    public function handover(EngineerHandover $handover)
    {
        $handover->load(['engineer', 'product', 'warehouse', 'creator', 'requestPart.serviceRequest.customer']);
        $url = fn (string $do) => ['title' => '', 'action' => route('engineer-stock.handover-step', $handover->id), 'fields' => ['do' => ['type' => 'hidden', 'value' => $do]]];
        $forms = [];
        if (PanelPermission::allowsRoute('engineer-stock.handover-step') && in_array($handover->status, EngineerHandover::OPEN, true)) {
            if ($handover->status === 'pending') {
                $f = $url('verify');
                $forms[] = ['title' => 'Engineer OTP', 'submit' => 'Verify OTP', 'text' => 'The engineer confirms the OTP in the app, or tells it to you here.', 'fields' => $f['fields'] + ['otp' => ['label' => 'OTP', 'required' => true, 'maxlength' => 6, 'hint' => Otp::hint($handover)]]] + $f;
                $forms[] = ['title' => 'New OTP', 'submit' => 'Send a new OTP', 'color' => 'outline-primary'] + $url('send');
            } else {
                $forms[] = ['title' => 'Confirm issue', 'submit' => 'Confirm Issue', 'color' => 'success', 'text' => 'Warehouse stock goes down and the units move to the engineer.'] + $url('confirm');
            }
            $forms[] = ['title' => 'Cancel handover', 'submit' => 'Cancel handover', 'color' => 'outline-danger', 'text' => 'The units become available again.'] + $url('cancel');
        }

        return view('warehouse.module.show', [
            'heading' => $handover->handover_number, 'status' => self::badge(EngineerHandover::STATUSES, $handover->status), 'back' => route('engineer-stock.handovers'), 'forms' => $forms,
            'links' => [$handover->engineer_stock_id ? ['Engineer Stock Record', route('engineer-stock.show', $handover->engineer_stock_id)] : null, $handover->request_part_id && PanelPermission::allowsRoute('spare-parts.view') ? ['Spare Parts Request', route('spare-parts.view', $handover->request_part_id)] : null],
            'facts' => ['Spare Request ID' => $handover->request_part_id ? '#'.$handover->request_part_id : null, 'Engineer' => self::person($handover->engineer), 'Service Request' => $handover->requestPart?->serviceRequest?->request_id, 'Customer' => $handover->requestPart?->serviceRequest ? self::person($handover->requestPart->serviceRequest->customer) : null, 'Issuing Warehouse' => $handover->warehouse?->name, 'Product' => $handover->product ? "{$handover->product->product_name} ({$handover->product->sku})" : null, 'Quantity' => $handover->quantity,
                'Issued by' => self::person($handover->creator), 'Issue Date' => self::date($handover->issue_date), 'OTP confirmed' => $handover->verified_at ? self::date($handover->verified_at, 'd M Y, h:i A').($handover->verified_via === 'app' ? ' in the engineer app' : ' at the warehouse') : null, 'Remarks' => $handover->remarks],
            'tables' => [['Serial numbers', ['SRB Serial', 'Manufacturer Serial', 'Status'], $handover->serials()->map(fn ($s) => [$s->final_serial, $s->manual_serial ?? '—', self::badge(ProductSerial::STATUSES, $s->status)])]],
        ]);
    }

    public function handoverStep(Request $request, EngineerHandover $handover)
    {
        $d = $request->validate(['do' => 'required|in:verify,send,confirm,cancel', 'otp' => 'nullable|string|max:10|required_if:do,verify']);

        return $this->step(fn () => match ($d['do']) {
            'verify' => $this->handovers->verify($handover, $d['otp'], 'office'), 'send' => $this->handovers->sendOtp($handover), 'confirm' => $this->handovers->confirm($handover), 'cancel' => $this->handovers->cancel($handover),
        }, ['verify' => 'OTP confirmed. Now confirm the issue.', 'send' => 'A new OTP was sent to the engineer.', 'confirm' => 'Issued. The units are on the engineer\'s account.', 'cancel' => 'Handover cancelled. The units are available again.'][$d['do']]);
    }

    public function decline(Request $request, Part $part)
    {
        $d = $request->validate(['reason' => 'required|string|max:255']);
        abort_unless(self::requests()->whereKey($part->id)->exists(), 422, 'This request is already handled.');
        $part->update(['status' => 'warehouse_rejected', 'warehouse_rejected_at' => now(), 'rejection_reason' => $d['reason']]);

        return redirect()->route('engineer-stock.requests')->with('success', 'Request declined.');
    }

    public function show(EngineerStock $stock)
    {
        $stock->load(['engineer', 'product', 'warehouse', 'requestPart.serviceRequest', 'issuer', 'serials', 'logs.serviceRequest', 'logs.creator', 'logs.warehouse']);
        $free = $stock->free();
        $serialText = ProductSerial::whereIn('id', $stock->logs->pluck('serial_ids')->flatten()->filter())->get()->mapWithKeys(fn ($s) => [$s->id => $s->final_serial]);
        $serialField = $stock->serials->isNotEmpty() ? ['serials' => ['label' => 'Serial numbers', 'type' => 'textarea', 'required' => true, 'max' => 50000, 'hint' => 'One per unit.']] : [];
        $case = $stock->requestPart?->request_id;
        $forms = [];
        if ($free > 0 && PanelPermission::allowsRoute('engineer-stock.consume')) {
            $forms[] = ['title' => 'Record Consumption', 'action' => route('engineer-stock.consume', $stock->id), 'submit' => 'Record', 'fields' => [
                'service_request_id' => ['label' => 'Service Request', 'type' => 'select', 'required' => true, 'value' => $case, 'options' => ServiceRequest::with('customer')->whereNull('deleted_at')->when($case, fn ($q) => $q->whereKey($case), fn ($q) => $q->whereNotIn('status', ['cancelled', 'expired']))->latest('id')->limit(500)->get()->mapWithKeys(fn ($r) => [$r->id => $r->request_id.($r->customer ? ' · '.self::person($r->customer) : '')])->all()],
                'quantity' => ['label' => 'Quantity used', 'type' => 'number', 'min' => 1, 'max' => $free, 'required' => true, 'value' => 1], ...$serialField, 'remarks' => ['label' => 'Remarks'],
            ]];
        }
        if ($free > 0 && PanelPermission::allowsRoute('engineer-stock.return')) {
            $forms[] = ['title' => 'Record Return', 'action' => route('engineer-stock.return', $stock->id), 'submit' => 'Send for verification', 'color' => 'outline-primary', 'text' => 'Warehouse stock goes up after the returned units are checked.', 'fields' => [
                'warehouse_id' => ['label' => 'Return to', 'type' => 'select', 'required' => true, 'options' => self::warehouses(), 'value' => $stock->warehouse_id ?? BranchStockService::defaultWarehouseId()],
                'quantity' => ['label' => 'Quantity returned', 'type' => 'number', 'min' => 1, 'max' => $free, 'required' => true, 'value' => 1], ...$serialField, 'remarks' => ['label' => 'Remarks'],
            ]];
        }

        return view('warehouse.module.show', [
            'heading' => $stock->issue_number, 'back' => route('engineer-stock.index'),
            'facts' => ['Engineer Name' => self::person($stock->engineer), 'Product' => $stock->product?->product_name, 'SKU' => $stock->product?->sku, 'Issue Date' => self::date($stock->issue_date), 'From' => $stock->warehouse?->name, 'Service Request' => $stock->requestPart?->serviceRequest?->request_id, 'Issued by' => self::person($stock->issuer), 'Issued' => $stock->issued_quantity, 'Consumed' => $stock->consumed_quantity, 'Returned' => $stock->returned_quantity,
                'Transferred' => $stock->transferred_quantity ?: null, 'With the engineer' => $stock->held(), 'Serial numbers held' => $stock->serials->map->final_serial->implode(', '), 'Remarks' => $stock->remarks],
            'tables' => [['Stock history', ['Date', 'Step', 'Quantity', 'Service Request', 'Serial numbers', 'Status', 'By', 'Remarks'], $stock->logs->sortByDesc('id')->map(fn ($l) => [$l->created_at->format('d M Y, h:i A'), self::TYPES[$l->type], $l->quantity.($l->damaged_quantity ? " ({$l->damaged_quantity} damaged)" : ''), $l->serviceRequest?->request_id ?? '—',
                collect($l->serial_ids)->map(fn ($id) => $serialText[$id] ?? "#{$id}")->implode(', ') ?: '—', ['done' => 'Done', 'pending' => 'To be verified', 'rejected' => 'Return refused'][$l->status] ?? $l->status, self::person($l->creator), $l->remarks])]],
            'forms' => $forms,
        ]);
    }

    public function consume(Request $request, EngineerStock $stock)
    {
        $d = $request->validate(['service_request_id' => 'required|exists:service_requests,id', 'quantity' => 'required|integer|min:1', 'serials' => 'nullable|string|max:50000', 'remarks' => 'nullable|string|max:255']);

        return $this->step(fn () => $this->service->consume($stock, (int) $d['quantity'], Serials::parse($d['serials'] ?? null), (int) $d['service_request_id'], $d['remarks'] ?? null), 'Consumption recorded.');
    }

    public function returnStock(Request $request, EngineerStock $stock)
    {
        $d = $request->validate(['warehouse_id' => 'required|exists:warehouses,id', 'quantity' => 'required|integer|min:1', 'serials' => 'nullable|string|max:50000', 'remarks' => 'nullable|string|max:255']);

        return $this->step(fn () => $this->service->requestReturn($stock, (int) $d['quantity'], Serials::parse($d['serials'] ?? null), (int) $d['warehouse_id'], $d['remarks'] ?? null), 'Return recorded. The warehouse must verify it.');
    }

    public function returns(Request $request)
    {
        $status = $request->input('status') ?: 'pending';

        return $this->listing($request, self::TITLE + [
            'tabs' => $this->tabs('returns'), 'rows' => EngineerStockLog::with(['stock.engineer', 'stock.product', 'warehouse'])->where('type', 'return')->when(in_array($status, ['pending', 'done', 'rejected'], true), fn ($q) => $q->where('status', $status))->latest('id'),
            'filters' => ['status' => ['Status', 'select', ['pending' => 'To verify', 'done' => 'Verified', 'rejected' => 'Refused']]],
            'columns' => ['Date' => fn ($l) => self::date($l->created_at), 'Issue No.' => fn ($l) => self::link(route('engineer-stock.show', $l->engineer_stock_id), $l->stock?->issue_number), 'Engineer' => fn ($l) => self::person($l->stock?->engineer), 'Product' => fn ($l) => $l->stock?->product?->product_name, 'Quantity' => fn ($l) => $l->quantity, 'Damaged' => fn ($l) => $l->damaged_quantity, 'Return to' => fn ($l) => $l->warehouse?->name, 'Status' => fn ($l) => self::badge(['pending' => ['To verify', 'warning'], 'done' => ['Verified', 'success'], 'rejected' => ['Refused', 'danger']], $l->status)],
            'actions' => fn ($l) => [$l->status === 'pending' && PanelPermission::allowsRoute('engineer-stock.verify') ? ['Verify', route('engineer-stock.verify-form', $l->id)] : null],
        ]);
    }

    public function verifyForm(EngineerStockLog $log)
    {
        abort_if($log->type !== 'return' || $log->status !== 'pending', 422, 'This return is already verified.');
        $log->load(['stock.engineer', 'stock.product', 'warehouse', 'creator']);
        $serials = ProductSerial::whereIn('id', $log->serial_ids ?? [])->get()->map->final_serial;
        $url = route('engineer-stock.verify', $log->id);

        return view('warehouse.module.show', [
            'heading' => 'Verify return', 'back' => route('engineer-stock.returns'),
            'facts' => ['Engineer' => self::person($log->stock->engineer), 'Product' => $log->stock->product?->product_name, 'Issue No.' => $log->stock->issue_number, 'Quantity returned' => $log->quantity, 'Return to' => $log->warehouse?->name, 'Serial numbers' => $serials->implode(', '), 'Recorded by' => self::person($log->creator).', '.self::date($log->created_at), 'Remarks' => $log->remarks],
            'forms' => [
                ['title' => 'Accept', 'action' => $url, 'submit' => 'Accept and update stock', 'color' => 'success', 'text' => 'Good units are added to warehouse stock. Damaged units go to Damaged Stock.', 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'accept'], 'damaged' => ['label' => 'Of these, damaged', 'type' => 'number', 'min' => 0, 'max' => $log->quantity, 'value' => 0, 'required' => true], ...($serials->isNotEmpty() ? ['damaged_serials' => ['label' => 'Serial numbers of the damaged units', 'type' => 'textarea']] : []), 'note' => ['label' => 'Note / damage reason']]],
                ['title' => 'Refuse', 'action' => $url, 'submit' => 'Refuse return', 'color' => 'outline-danger', 'text' => 'The units stay on the engineer\'s account.', 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'refuse'], 'note' => ['label' => 'Reason', 'required' => true]]],
            ],
        ]);
    }

    public function verify(Request $request, EngineerStockLog $log)
    {
        $d = $request->validate(['decision' => 'required|in:accept,refuse', 'damaged' => 'nullable|integer|min:0', 'damaged_serials' => 'nullable|string|max:20000', 'note' => 'nullable|string|max:255|required_if:decision,refuse']);

        return $this->step(fn () => $this->service->verifyReturn($log, $d['decision'] === 'accept', (int) ($d['damaged'] ?? 0), Serials::parse($d['damaged_serials'] ?? null), $d['note'] ?? null), $d['decision'] === 'accept' ? 'Return verified. Stock is updated.' : 'Return refused.', fn () => route('engineer-stock.returns'));
    }
}
