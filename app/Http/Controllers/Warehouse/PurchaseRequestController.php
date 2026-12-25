<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Models\Vendor;
use App\Models\VendorPurchaseOrder;
use App\Models\Warehouse;
use App\Services\StaffAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Row 95: purchase escalation when stock is unavailable: open → ordered (vendor + bill / PO) → received.
 */
class PurchaseRequestController extends Controller
{
    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $status = $request->input('status');
        $q = trim((string) $request->input('q'));
        $requests = PurchaseRequest::with(['product', 'requestPart.serviceRequest', 'vendor', 'vendorBill', 'requester', 'handler', 'warehouse'])
            ->when($status === 'overdue', fn ($w) => $w->whereIn('status', ['open', 'ordered'])->whereDate('expected_date', '<', today()))
            ->when($status && $status !== 'overdue', fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('pr_number', 'like', "%{$q}%")->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', "%{$q}%"))))
            ->orderByRaw("FIELD(status,'open','ordered','received','cancelled')")->orderByRaw("FIELD(priority,'urgent','normal')")->latest('id')
            ->paginate(25)->withQueryString();
        $counts = PurchaseRequest::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        $counts['overdue'] = PurchaseRequest::whereIn('status', ['open', 'ordered'])->whereDate('expected_date', '<', today())->count();

        return view('warehouse.purchase-requests.index', [
            'requests' => $requests, 'counts' => $counts, 'status' => $status, 'q' => $q,
            'vendors' => Vendor::orderBy('company_name')->get(['id', 'company_name', 'first_name', 'last_name']),
            'bills' => VendorPurchaseOrder::latest('id')->limit(100)->get(['id', 'po_number', 'invoice_number', 'vendor_id']),
            'products' => Product::whereNull('deleted_at')->orderBy('product_name')->get(['id', 'product_name', 'sku', 'stock_quantity']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1|max:100000',
            'request_part_id' => 'nullable|exists:service_request_product_request_parts,id',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'priority' => 'required|in:normal,urgent',
            'expected_date' => 'nullable|date|after_or_equal:today',
            'reason' => 'nullable|string|max:1000',
        ]);
        if (! empty($data['request_part_id']) && PurchaseRequest::where('request_part_id', $data['request_part_id'])->whereIn('status', ['open', 'ordered'])->exists()) {
            return back()->withErrors(['quantity' => 'This part request is already escalated to purchase.']);
        }

        $pr = DB::transaction(function () use ($data) {
            $prefix = 'PR-'.now()->format('Ym').'-';
            $last = PurchaseRequest::where('pr_number', 'like', $prefix.'%')->lockForUpdate()->max('pr_number');

            return PurchaseRequest::create($data + [
                'pr_number' => $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT),
                'status' => 'open',
                'requested_by' => auth('staff_web')->id(),
            ]);
        });

        $name = $pr->product?->product_name;
        StaffAlert::send(($pr->priority === 'urgent' ? 'URGENT purchase request' : 'Purchase request').' '.$pr->pr_number,
            "{$name} × {$pr->quantity} is not in stock and must be bought.".($pr->reason ? " {$pr->reason}" : ''), 'purchase', 'purchase-requests.index', ['q' => $pr->pr_number]);

        return back()->with('success', "Escalated to purchase as {$pr->pr_number}.");
    }

    public function update(Request $request, PurchaseRequest $purchaseRequest)
    {
        $data = $request->validate([
            'status' => 'required|in:open,ordered,received,cancelled',
            'vendor_id' => 'nullable|required_if:status,ordered|exists:vendors,id',
            'vendor_purchase_order_id' => 'nullable|exists:vendor_purchase_orders,id',
            'expected_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ], ['vendor_id.required_if' => 'Choose the vendor the stock is ordered from.']);

        if (in_array($purchaseRequest->status, ['received', 'cancelled'], true) && $data['status'] !== $purchaseRequest->status) {
            return back()->withErrors(['status' => "{$purchaseRequest->pr_number} is already {$purchaseRequest->status}; its status cannot be changed."]);
        }

        $changes = $data + ['handled_by' => auth('staff_web')->id()];
        if ($data['status'] === 'ordered' && ! $purchaseRequest->ordered_at) {
            $changes['ordered_at'] = now();
        }
        if ($data['status'] === 'received' && ! $purchaseRequest->received_at) {
            $changes['received_at'] = now();
        }
        $purchaseRequest->update($changes);

        // Tell whoever escalated it (e.g. the service desk) about the progress.
        if ($purchaseRequest->wasChanged('status') && $purchaseRequest->requested_by) {
            StaffAlert::send("Purchase {$purchaseRequest->pr_number}: {$purchaseRequest->statusLabel()}",
                ($purchaseRequest->product?->product_name ?? 'Item')." × {$purchaseRequest->quantity}"
                .($purchaseRequest->status === 'received' ? ' is in stock now. The spare part can be issued.' : '.'),
                'purchase', 'purchase-requests.index', ['q' => $purchaseRequest->pr_number], [$purchaseRequest->requested_by]);
        }

        return back()->with('success', "{$purchaseRequest->pr_number} updated.");
    }
}
