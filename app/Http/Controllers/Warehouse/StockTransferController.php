<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use App\Services\Warehouse\EngineerStockService;
use App\Services\Warehouse\Racks;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use Illuminate\Http\Request;

/** Stock transfer between warehouses, branches and engineers, with approval and partial receipt. */
class StockTransferController extends Controller
{
    use Listing;

    public function __construct(private StockTransferService $service) {}


    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $like = self::like($request);
        $status = $request->input('status');
        $type = $request->input('type');
        $counts = StockTransfer::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        return $this->listing($request, [
            'title' => 'Stock Transfers', 'subtitle' => 'Move stock between warehouses, branches and engineers. Every transfer is approved before it is dispatched.', 'export' => 'stock-transfers',
            'buttons' => [['New Transfer', route('stock-transfers.create'), 'stock-transfers.create']],
            'cards' => [['Awaiting approval', $counts['requested'] ?? 0, 'warning'], ['To dispatch', $counts['approved'] ?? 0, 'info'], ['In transit', ($counts['dispatched'] ?? 0) + ($counts['partial'] ?? 0), 'primary'], ['Received', $counts['received'] ?? 0, 'success']],
            'rows' => StockTransfer::with(['fromWarehouse', 'toWarehouse', 'fromEngineer', 'toEngineer', 'items.product', 'requester'])->when(isset(StockTransfer::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when(in_array($type, ['warehouse', 'branch', 'engineer'], true), fn ($q) => $q->where('transfer_type', $type))
                ->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('transfer_number', 'like', $like)->orWhereHas('items.product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))))->latest('id'),
            'filters' => ['q' => ['Search', 'text', 'Number, product or SKU'], 'status' => ['Status', 'select', array_map(fn ($s) => $s[0], StockTransfer::STATUSES)], 'type' => ['Type', 'select', ['warehouse' => 'Between warehouses', 'branch' => 'Between branches', 'engineer' => 'Engineer transfer']], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => [
                'Transfer Number' => fn ($t) => self::link(route('stock-transfers.show', $t->id), $t->transfer_number), 'Date' => fn ($t) => self::date($t->transfer_date ?? $t->created_at), 'Type' => fn ($t) => $t->typeLabel(), 'From' => fn ($t) => $t->fromName(), 'To' => fn ($t) => $t->toName(),
                'Products' => fn ($t) => $t->items->map(fn ($i) => $i->product?->product_name)->implode(', '), 'Units' => fn ($t) => (int) $t->items->sum('quantity'), 'Requested by' => fn ($t) => self::person($t->requester), 'Status' => fn ($t) => self::badge(StockTransfer::STATUSES, $t->status),
            ],
            'actions' => fn ($t) => [['Open', route('stock-transfers.show', $t->id)], ['Print', route('stock-transfers.print', $t->id), true]],
        ]);
    }

    public function create(EngineerStockService $engineers)
    {
        $places = ['Warehouses and branches' => collect(self::warehouses())->mapWithKeys(fn ($n, $id) => ["w:{$id}" => $n])->all(), 'Engineers' => collect(self::engineers())->mapWithKeys(fn ($n, $id) => ["e:{$id}" => $n])->all()];
        $stock = [];
        foreach (StockController::rows() as $r) {
            if ($r['available'] > 0) {
                $stock["w:{$r['warehouse_id']}"][$r['product']->id] = $r['available'];
            }
        }
        foreach (self::engineers() as $id => $name) {
            foreach ($engineers->transferable($id)->get() as $s) {
                $stock["e:{$id}"][$s->product_id] = ($stock["e:{$id}"][$s->product_id] ?? 0) + $s->free();
            }
        }

        return view('warehouse.stock-transfers.create', ['places' => $places, 'products' => self::products(), 'stock' => $stock, 'serialized' => \App\Models\Product::where('product_type', 'serialized')->pluck('id'), 'me' => self::person(auth('staff_web')->user()),
            'racks' => \App\Models\WarehouseRack::active()->orderBy('rack_name')->get()->groupBy(fn ($r) => "w:{$r->warehouse_id}")->map(fn ($g) => $g->map(fn ($r) => ['id' => $r->id, 'label' => $r->label()])->values())]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'from' => 'required|string|max:20', 'to' => 'required|string|max:20|different:from', 'transfer_date' => 'required|date', 'lines' => 'required|array|min:1|max:100',
            'lines.*.product_id' => 'nullable|exists:products,id', 'lines.*.quantity' => 'nullable|integer|min:1|max:100000', 'lines.*.serials' => 'nullable|string|max:50000', 'lines.*.warehouse_rack_id' => 'nullable|exists:warehouse_racks,id', 'reason' => 'required|string|max:255', 'notes' => 'nullable|string|max:1000',
        ], ['to.different' => 'The destination must be different from the source.']);

        return $this->step(fn () => $this->service->request($d['from'], $d['to'], $d['lines'], $d['notes'] ?? null, auth('staff_web')->id(), $d['transfer_date'], $d['reason']), fn ($t) => "Transfer {$t->transfer_number} requested. It needs approval before dispatch.", fn ($t) => route('stock-transfers.show', $t->id));
    }

    public function show(StockTransfer $transfer)
    {
        $transfer->load(['items.product', 'items.rack', 'fromWarehouse.branch', 'toWarehouse.branch', 'fromEngineer', 'toEngineer', 'requester', 'approver', 'dispatcher', 'receiver']);
        $id = $transfer->id;
        $may = fn (string $r) => PanelPermission::allowsRoute("stock-transfers.{$r}");
        $serials = ProductSerial::whereIn('id', $transfer->items->pluck('serial_ids')->flatten()->filter())->with('rack')->get()->keyBy('id');
        $codes = fn ($item) => collect($item->serial_ids)->map(fn ($s) => $serials->get($s))->filter();
        $forms = [];
        if ($transfer->status === 'requested' && $may('approve')) {
            $forms[] = ['title' => 'Approve', 'action' => route('stock-transfers.approve', $id), 'submit' => 'Approve', 'color' => 'success', 'text' => 'The stock is reserved until it is dispatched.', 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'approve'], 'note' => ['label' => 'Note', 'maxlength' => 500]]];
            $forms[] = ['title' => 'Reject', 'action' => route('stock-transfers.approve', $id), 'submit' => 'Reject', 'color' => 'outline-danger', 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'reject'], 'note' => ['label' => 'Reason', 'required' => true, 'maxlength' => 500]]];
        }
        if ($transfer->status === 'approved' && $may('dispatch')) {
            $fields = [];
            foreach ($transfer->items->filter(fn ($i) => $i->product?->isSerialized()) as $i) {
                $fixed = $codes($i)->map(fn ($s) => $s->final_serial)->implode(', ');
                $eg = $fixed ?: ProductSerial::where('product_id', $i->product_id)->whereNull('deleted_at')->where('status', 'with_engineer')->whereHas('engineerStock', fn ($s) => $s->where('engineer_id', $transfer->from_engineer_id))->limit(4)->get()->map->final_serial->implode(', ');
                $fields["serials[{$i->id}]"] = ['label' => "{$i->product->product_name}: scan {$i->quantity} serial number(s)", 'type' => 'textarea', 'rows' => 3, 'max' => 50000, 'required' => true, 'hint' => $fixed ? "Scan exactly these units: {$fixed}" : 'One per line.'.($eg ? " With the engineer: {$eg}…" : '')];
            }
            $forms[] = ['title' => 'Dispatch', 'action' => route('stock-transfers.dispatch', $id), 'submit' => 'Dispatch', 'text' => "Stock leaves {$transfer->fromName()} and is in transit.", 'fields' => $fields];
        }
        if (in_array($transfer->status, ['dispatched', 'partial'], true) && $may('receive')) {
            $fields = [];
            foreach ($transfer->items->filter(fn ($i) => $i->outstanding() > 0) as $i) {
                $left = $i->outstanding();
                $fields["items[{$i->id}][received]"] = ['label' => "{$i->product?->product_name}: received in good condition", 'type' => 'number', 'min' => 0, 'max' => $left, 'value' => $left, 'required' => true, 'hint' => "{$left} in transit"];
                $fields["items[{$i->id}][damaged]"] = ['label' => 'Received damaged', 'type' => 'number', 'min' => 0, 'max' => $left, 'value' => 0];
                if ($i->serial_ids) {
                    $fields["items[{$i->id}][serials]"] = ['label' => 'Scan the units received in good condition', 'type' => 'textarea', 'rows' => 3, 'max' => 50000, 'hint' => 'One serial number per line. On the way: '.$codes($i)->where('status', 'in_transit')->map(fn ($s) => $s->final_serial)->implode(', ')];
                    $fields["items[{$i->id}][damaged_serials]"] = ['label' => 'Serial numbers received damaged', 'type' => 'textarea', 'max' => 50000];
                }
                if ($transfer->to_warehouse_id) {
                    $fields["items[{$i->id}][warehouse_rack_id]"] = ['label' => 'Put into rack / bin', 'type' => 'select', 'options' => Racks::options($transfer->to_warehouse_id), 'value' => $i->warehouse_rack_id];
                }
            }
            $forms[] = ['title' => 'Receive', 'action' => route('stock-transfers.receive', $id), 'submit' => 'Confirm receipt', 'color' => 'success', 'text' => "Good units are added to {$transfer->toName()}.", 'fields' => $fields + ['close' => ['label' => 'Close the transfer: units not entered here are missing', 'type' => 'checkbox'], 'note' => ['label' => 'Note (required for missing or damaged units)', 'maxlength' => 500]]];
        }
        if (in_array($transfer->status, ['requested', 'approved'], true) && $may('cancel')) {
            $forms[] = ['title' => 'Cancel transfer', 'action' => route('stock-transfers.cancel', $id), 'submit' => 'Cancel transfer', 'color' => 'outline-secondary', 'fields' => ['note' => ['label' => 'Reason', 'required' => true, 'maxlength' => 500]]];
        }
        $at = fn ($d, $who) => $d ? self::date($d, 'd M Y, h:i A').' by '.self::person($who) : null;

        return view('warehouse.module.show', [
            'heading' => $transfer->transfer_number, 'status' => self::badge(StockTransfer::STATUSES, $transfer->status), 'back' => route('stock-transfers.index'), 'links' => [['Print', route('stock-transfers.print', $id), true]], 'forms' => $forms,
            'facts' => ['Type' => $transfer->typeLabel(), 'Transfer Date' => self::date($transfer->transfer_date ?? $transfer->created_at), 'From' => $transfer->fromName().($transfer->fromWarehouse?->branch ? ' · '.$transfer->fromWarehouse->branch->name : ''), 'To' => $transfer->toName().($transfer->toWarehouse?->branch ? ' · '.$transfer->toWarehouse->branch->name : ''),
                'Requested' => $at($transfer->created_at, $transfer->requester), ($transfer->status === 'rejected' ? 'Rejected' : 'Approved') => $at($transfer->approved_at, $transfer->approver), 'Dispatched' => $at($transfer->dispatched_at, $transfer->dispatcher), 'Last received' => $at($transfer->received_at, $transfer->receiver),
                'Reason' => $transfer->reason, 'Decision note' => $transfer->decision_note, 'Discrepancy' => $transfer->discrepancy_note, 'Remarks' => $transfer->notes],
            'tables' => [['Products', ['Product', 'SKU', 'Available at source', 'Transfer Quantity', 'Received', 'Damaged', 'Missing', 'Current Rack', 'Destination Rack', 'Serial numbers (manufacturer)'], $transfer->items->map(fn ($i) => [
                $i->product?->product_name, $i->product?->sku, in_array($transfer->status, ['requested', 'approved'], true) && $i->product ? $this->service->availableAt($transfer, $i->product) : '—', $i->quantity, $i->received_quantity, $i->damaged_quantity, $i->missing_quantity,
                $codes($i)->map(fn ($s) => $s->rack?->label())->filter()->unique()->implode(', ') ?: '—', $i->rack?->label() ?? '—',
                $codes($i)->map(fn ($s) => $s->final_serial.($s->manual_serial ? " ({$s->manual_serial})" : '').($s->status === 'lost' ? ' – missing' : ''))->implode(', ') ?: ($i->product?->isSerialized() ? 'Entered at dispatch' : '—'),
            ])]],
        ]);
    }

    public function print(StockTransfer $transfer)
    {
        $transfer->load(['items.product', 'fromWarehouse', 'toWarehouse', 'fromEngineer', 'toEngineer', 'requester', 'approver']);
        $serials = ProductSerial::whereIn('id', $transfer->items->pluck('serial_ids')->flatten()->filter())->get()->mapWithKeys(fn ($s) => [$s->id => $s->final_serial]);

        return view('warehouse.module.print', [
            'title' => 'Stock Transfer', 'number' => $transfer->transfer_number, 'sign' => ['Sent by', 'Received by'],
            'facts' => ['Date' => self::date($transfer->transfer_date ?? $transfer->created_at), 'From' => $transfer->fromName(), 'To' => $transfer->toName(), 'Status' => $transfer->statusLabel(), 'Requested by' => self::person($transfer->requester), 'Approved by' => $transfer->status === 'rejected' ? null : self::person($transfer->approver), 'Reason' => $transfer->reason, 'Remarks' => $transfer->notes],
            'heads' => ['#', 'Product', 'SKU', 'Quantity', 'Received', 'Damaged', 'Missing', 'Serial numbers'],
            'rows' => $transfer->items->values()->map(fn ($i, $n) => [$n + 1, $i->product?->product_name, $i->product?->sku, $i->quantity, $i->received_quantity, $i->damaged_quantity, $i->missing_quantity, collect($i->serial_ids)->map(fn ($s) => $serials[$s] ?? '')->filter()->implode(', ')]),
        ]);
    }

    public function approve(Request $request, StockTransfer $transfer)
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:500|required_if:decision,reject'], ['note.required_if' => 'Give a reason for rejecting the transfer.']);
        $me = auth('staff_web')->id();

        return $this->step(fn () => $d['decision'] === 'approve' ? $this->service->approve($transfer, $me, $d['note'] ?? null) : $this->service->reject($transfer, $me, $d['note']), $d['decision'] === 'approve' ? 'Transfer approved.' : 'Transfer rejected.');
    }

    public function send(Request $request, StockTransfer $transfer)
    {
        $d = $request->validate(['serials' => 'nullable|array', 'serials.*' => 'nullable|string|max:50000']);

        return $this->step(fn () => $this->service->dispatch($transfer, $d['serials'] ?? [], auth('staff_web')->id()), "Dispatched. Stock has left {$transfer->fromName()}.");
    }

    public function receive(Request $request, StockTransfer $transfer)
    {
        $d = $request->validate(['items' => 'required|array', 'items.*.received' => 'nullable|integer|min:0', 'items.*.damaged' => 'nullable|integer|min:0', 'items.*.serials' => 'nullable|string|max:50000', 'items.*.damaged_serials' => 'nullable|string|max:50000', 'items.*.warehouse_rack_id' => 'nullable|exists:warehouse_racks,id', 'close' => 'nullable|boolean', 'note' => 'nullable|string|max:500']);

        return $this->step(fn () => $this->service->receive($transfer, $d['items'], (bool) ($d['close'] ?? false), $d['note'] ?? null, auth('staff_web')->id()), fn ($t) => $t->status === 'partial' ? 'Receipt recorded. The remaining units are still in transit.' : 'Received. The transfer is complete.');
    }

    public function cancel(Request $request, StockTransfer $transfer)
    {
        $d = $request->validate(['note' => 'required|string|max:500']);

        return $this->step(fn () => $this->service->cancel($transfer, $d['note']), 'Transfer cancelled.');
    }
}
