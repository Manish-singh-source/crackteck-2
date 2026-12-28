<?php

namespace App\Http\Controllers\Warehouse;

use App\Helpers\FileUpload;
use App\Http\Controllers\Controller;
use App\Models\DamagedStock;
use App\Models\Product;
use App\Services\Warehouse\DamagedStockService;
use App\Services\Warehouse\Serials;
use App\Support\PanelPermission;
use Illuminate\Http\Request;

/** Damaged stock: report, warranty claim, repair, scrap with approval. */
class DamagedStockController extends Controller
{
    use Listing;

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $like = self::like($request);
        $status = $request->input('status');
        $count = fn (array $s) => (int) DamagedStock::whereIn('status', $s)->sum('quantity');

        return $this->listing($request, [
            'title' => 'Damaged Stock Register', 'subtitle' => 'Damaged units are kept apart from available stock.', 'export' => 'damaged-stock',
            'buttons' => [['Report Damage', route('damaged-stock.create'), 'damaged-stock.create'], ['Returns', route('stock-returns.index'), 'stock-returns.index'], ['Scrap Items', route('scrap-items.index'), 'scrap-items.index']],
            'cards' => [['Damaged', $count(['damaged']), 'warning'], ['Warranty claims', $count(['warranty_claim']), 'info'], ['In repair', $count(['repair']), 'primary'], ['Scrap to approve', $count(['scrap_requested']), 'danger'], ['Scrapped', $count(['scrapped'])]],
            'rows' => DamagedStock::with(['product', 'serial', 'warehouse'])->when($status === 'open', fn ($q) => $q->whereIn('status', DamagedStock::OPEN))->when(isset(DamagedStock::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('damage_number', 'like', $like)->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))->orWhereHas('serial', fn ($s) => $s->where('auto_generated_serial', 'like', $like)->orWhere('manual_serial', 'like', $like))))->latest('id'),
            'filters' => ['q' => ['Search', 'text', 'Product, SKU or serial'], 'status' => ['Status', 'select', ['open' => 'All still in the warehouse'] + array_map(fn ($s) => $s[0], DamagedStock::STATUSES)], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)]],
            'columns' => ['Number' => fn ($d) => self::link(route('damaged-stock.show', $d->id), $d->damage_number), 'Product Name' => fn ($d) => $d->product?->product_name, 'SKU' => fn ($d) => $d->product?->sku, 'Serial Number' => fn ($d) => $d->serial?->final_serial ?? '—', 'Quantity' => fn ($d) => $d->quantity, 'Warehouse / Branch' => fn ($d) => $d->warehouse?->name,
                'Damage Date' => fn ($d) => self::date($d->damage_date), 'Damage Reason' => fn ($d) => $d->reason, 'Found at' => fn ($d) => DamagedStock::SOURCES[$d->source] ?? $d->source, 'Status' => fn ($d) => self::badge(DamagedStock::STATUSES, $d->status)],
            'actions' => fn ($d) => [['Open', route('damaged-stock.show', $d->id)]],
        ]);
    }

    public function create()
    {
        return view('warehouse.module.form', [
            'title' => 'Report Damage', 'subtitle' => 'The units leave available stock at once and are tracked here.', 'back' => route('damaged-stock.index'), 'action' => route('damaged-stock.store'), 'submit' => 'Report Damage',
            'fields' => [
                'product_id' => ['label' => 'Product', 'type' => 'select', 'options' => self::products(), 'required' => true], 'warehouse_id' => ['label' => 'Warehouse / Branch', 'type' => 'select', 'options' => self::warehouses(), 'required' => true],
                'quantity' => ['label' => 'Quantity', 'type' => 'number', 'min' => 1, 'required' => true, 'value' => 1, 'col' => 'col-md-3'], 'damage_date' => ['label' => 'Date', 'type' => 'date', 'value' => now(), 'max' => now()->toDateString(), 'required' => true, 'col' => 'col-md-3'], 'reason' => ['label' => 'Damage Reason', 'required' => true],
                'serials' => ['label' => 'Serial numbers (serialized products)', 'type' => 'serials', 'max' => 20000, 'hint' => 'One per unit.'], 'remarks' => ['label' => 'Remarks', 'type' => 'textarea'], 'photos' => ['label' => 'Photos / Attachments', 'type' => 'file', 'multiple' => true, 'hint' => 'Up to 5 files, 5 MB each'],
            ],
        ]);
    }

    public function store(Request $request, DamagedStockService $service)
    {
        $d = $request->validate(['product_id' => 'required|exists:products,id', 'warehouse_id' => 'required|exists:warehouses,id', 'quantity' => 'required|integer|min:1|max:10000', 'damage_date' => 'required|date|before_or_equal:today', 'reason' => 'required|string|max:255', 'remarks' => 'nullable|string|max:1000', 'serials' => 'nullable|string|max:20000', 'photos' => 'nullable|array|max:5', 'photos.*' => 'file|mimes:pdf,jpg,jpeg,png|max:5120']);

        return $this->step(function () use ($request, $d, $service) {
            $photos = array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/damaged-stock/'), $request->file('photos', []));

            return $service->report(Product::findOrFail($d['product_id']), (int) $d['warehouse_id'], (int) $d['quantity'], Serials::parse($d['serials'] ?? null), ['reason' => $d['reason'], 'remarks' => $d['remarks'] ?? null, 'damage_date' => $d['damage_date'], 'photos' => $photos ?: null]);
        }, 'Damage reported. The units are out of available stock.', fn ($r) => count($r) === 1 ? route('damaged-stock.show', $r[0]->id) : route('damaged-stock.index', ['status' => 'damaged']));
    }

    public function show(DamagedStock $damaged)
    {
        $damaged->load(['product', 'serial', 'warehouse', 'vendor', 'reporter', 'logs.staff']);
        $may = PanelPermission::allows(auth('staff_web')->user(), 'Warehouse Damaged Stock Edit');
        $approve = PanelPermission::allows(auth('staff_web')->user(), 'Warehouse Damaged Stock Approve Scrap');
        $form = fn (string $to, string $title, string $submit, string $color, array $fields = [], ?string $text = null) => ['title' => $title, 'action' => route('damaged-stock.move', $damaged->id), 'submit' => $submit, 'color' => $color, 'text' => $text, 'fields' => ['to' => ['type' => 'hidden', 'value' => $to]] + $fields + ['note' => ['label' => 'Note', 'maxlength' => 500]]];
        // A customer's own unit goes back to the customer after a repair.
        $own = in_array($damaged->source, ['return', 'warranty'], true) && $damaged->serial ? [$form('given_back', 'Repaired, given back to the customer', 'Give back', 'outline-success')] : [];
        $forms = match ($damaged->status) {
            'damaged' => $may ? [
                $form('warranty_claim', 'Send for Warranty Claim', 'Send claim', 'info', ['claim_reference' => ['label' => 'Claim / courier reference', 'maxlength' => 100]], 'Claim with the vendor or brand.'),
                $form('repair', 'Mark for Repair', 'Send to repair', 'primary'), $form('scrap_requested', 'Mark as Scrap', 'Submit for approval', 'outline-danger', ['scrap_type' => ['label' => 'Scrap Type', 'type' => 'select', 'options' => DamagedStock::SCRAP_TYPES, 'value' => $damaged->scrap_type, 'required' => true]], 'Someone else must approve before the units are scrapped.'),
            ] : [],
            'warranty_claim' => $may ? [$form('restored', 'Repaired or replaced', 'Put back in stock', 'success', [], 'Use this when the same unit comes back working. For a new unit with another serial number, choose "Refunded or exchanged" and receive the new unit with a GRN.'), ...$own, $form('refunded', 'Refunded or exchanged', 'Close claim', 'secondary'), $form('damaged', 'Claim refused', 'Back to damaged', 'outline-danger')] : [],
            'repair' => $may ? [$form('restored', 'Repaired', 'Put back in stock', 'success'), ...$own, $form('damaged', 'Cannot be repaired', 'Back to damaged', 'outline-danger')] : [],
            'scrap_requested' => $approve ? [$form('scrapped', 'Approve scrap', 'Approve', 'danger', [], 'The units leave inventory for good.'), $form('damaged', 'Refuse scrap', 'Refuse', 'outline-secondary')] : [],
            default => [],
        };

        return view('warehouse.module.show', [
            'heading' => $damaged->damage_number, 'status' => self::badge(DamagedStock::STATUSES, $damaged->status), 'back' => route('damaged-stock.index'), 'forms' => $forms,
            'facts' => ['Product' => $damaged->product?->product_name, 'SKU' => $damaged->product?->sku, 'Serial Number' => $damaged->serial?->final_serial, 'Quantity' => $damaged->quantity, 'Warehouse / Branch' => $damaged->warehouse?->name, 'Damage Date' => self::date($damaged->damage_date), 'Damage Reason' => $damaged->reason, 'Found at' => (DamagedStock::SOURCES[$damaged->source] ?? $damaged->source).($damaged->source_ref ? ' '.$damaged->source_ref : ''),
                'Vendor' => $damaged->vendor?->displayName(), 'Vendor warranty until' => $damaged->serial?->warranty_end_date ? self::date($damaged->serial->warranty_end_date) : null, 'Claim reference' => $damaged->claim_reference, 'Scrap Type' => $damaged->scrap_type ? DamagedStock::SCRAP_TYPES[$damaged->scrap_type] ?? $damaged->scrap_type : null, 'Original GRN' => $damaged->serial?->receipt?->receipt_number, 'Reported by' => self::person($damaged->reporter), 'Remarks' => $damaged->remarks],
            'files' => collect($damaged->photos)->values()->map(fn ($p, $i) => ['Attachment '.($i + 1), str_starts_with($p, 'http') ? $p : asset($p)])->all(),
            'tables' => [['History', ['Date', 'Status', 'By', 'Note'], $damaged->logs->sortByDesc('id')->map(fn ($l) => [$l->created_at->format('d M Y, h:i A'), DamagedStock::STATUSES[$l->status][0] ?? $l->status, self::person($l->staff), $l->note])]],
        ]);
    }

    public function move(Request $request, DamagedStock $damaged, DamagedStockService $service)
    {
        // Deciding on scrap has its own permission, checked in the service.
        abort_unless($damaged->status === 'scrap_requested' || PanelPermission::allows(auth('staff_web')->user(), 'Warehouse Damaged Stock Edit'), 403);
        $d = $request->validate(['to' => 'required|in:'.implode(',', array_keys(DamagedStock::STATUSES)), 'note' => 'nullable|string|max:500', 'claim_reference' => 'nullable|string|max:100', 'scrap_type' => 'nullable|required_if:to,scrap_requested|in:'.implode(',', array_keys(DamagedStock::SCRAP_TYPES))]);

        return $this->step(function () use ($service, $damaged, $d) {
            if ($d['to'] === 'scrap_requested') {
                $damaged->update(['scrap_type' => $d['scrap_type']]);
            }

            return $service->move($damaged, $d['to'], $d['note'] ?? null, $d['claim_reference'] ?? null);
        }, fn ($r) => "{$r->damage_number}: ".DamagedStock::STATUSES[$r->status][0].'.');
    }
}
