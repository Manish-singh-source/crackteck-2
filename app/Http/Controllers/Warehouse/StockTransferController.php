<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockTransferService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Rows 118-120: stock transfer between warehouses / branches, with approval.
 */
class StockTransferController extends Controller
{
    public function __construct(private StockTransferService $service) {}

    public function index(Request $request)
    {
        $status = $request->input('status');
        $type = $request->input('type');
        $transfers = StockTransfer::with(['fromWarehouse.branch', 'toWarehouse.branch', 'requester', 'items'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('transfer_type', $type))
            ->latest('id')->paginate(25)->withQueryString();
        $counts = StockTransfer::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        return view('warehouse.stock-transfers.index', compact('transfers', 'counts', 'status', 'type'));
    }

    public function create()
    {
        $warehouses = Warehouse::with('branch')->where('status', 'active')->orderBy('name')->get();
        $products = Product::whereNull('deleted_at')->orderBy('product_name')->get(['id', 'product_name', 'sku']);
        $stock = WarehouseStock::where('quantity', '>', 0)->get()->groupBy('warehouse_id')->map(fn ($g) => $g->pluck('quantity', 'product_id'));

        return view('warehouse.stock-transfers.create', compact('warehouses', 'products', 'stock'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'from_warehouse_id' => 'required|exists:warehouses,id',
            'to_warehouse_id' => 'required|exists:warehouses,id|different:from_warehouse_id',
            'lines' => 'required|array|min:1',
            'lines.*.product_id' => 'nullable|exists:products,id',
            'lines.*.quantity' => 'nullable|integer|min:1|max:100000',
            'notes' => 'nullable|string|max:1000',
        ], ['to_warehouse_id.different' => 'The destination must be a different warehouse.']);

        $transfer = $this->service->request((int) $data['from_warehouse_id'], (int) $data['to_warehouse_id'], $data['lines'], $data['notes'] ?? null, auth('staff_web')->id());

        return redirect()->route('stock-transfers.show', $transfer->id)->with('success', "Transfer {$transfer->transfer_number} requested. It needs approval before dispatch.");
    }

    public function show(StockTransfer $transfer)
    {
        $transfer->load(['items.product', 'fromWarehouse.branch', 'toWarehouse.branch', 'requester', 'approver', 'dispatcher', 'receiver']);
        $tracked = ProductSerial::whereIn('product_id', $transfer->items->pluck('product_id'))->distinct()->pluck('product_id')->flip();
        $available = ProductSerial::whereIn('product_id', $tracked->keys())->where('warehouse_id', $transfer->from_warehouse_id)
            ->where('status', 'active')->get()->groupBy('product_id');
        $serials = ProductSerial::whereIn('id', $transfer->items->pluck('serial_ids')->flatten()->filter())->get()->keyBy('id');

        return view('warehouse.stock-transfers.show', compact('transfer', 'tracked', 'available', 'serials'));
    }

    public function approve(Request $request, StockTransfer $transfer)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:500|required_if:decision,reject'],
            ['note.required_if' => 'Give a reason for rejecting the transfer.']);

        return $this->step(fn () => $data['decision'] === 'approve'
            ? $this->service->approve($transfer, auth('staff_web')->id(), $data['note'] ?? null)
            : $this->service->reject($transfer, auth('staff_web')->id(), $data['note']),
            $data['decision'] === 'approve' ? 'Transfer approved.' : 'Transfer rejected.');
    }

    public function send(Request $request, StockTransfer $transfer)
    {
        $data = $request->validate(['serials' => 'nullable|array', 'serials.*' => 'nullable|string|max:5000']);

        return $this->step(fn () => $this->service->dispatch($transfer, $data['serials'] ?? [], auth('staff_web')->id()),
            'Dispatched. Stock has left the source warehouse.');
    }

    public function receive(StockTransfer $transfer)
    {
        return $this->step(fn () => $this->service->receive($transfer, auth('staff_web')->id()), 'Received. Stock added to the destination warehouse.');
    }

    public function cancel(Request $request, StockTransfer $transfer)
    {
        $data = $request->validate(['note' => 'required|string|max:500']);

        return $this->step(fn () => $this->service->cancel($transfer, $data['note']), 'Transfer cancelled.');
    }

    private function step(callable $action, string $message)
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('success', $message);
    }
}
