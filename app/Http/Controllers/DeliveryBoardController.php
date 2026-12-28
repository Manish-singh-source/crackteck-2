<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Staff;
use App\Services\OrderDeliveryService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Delivery board: assign, track, update and settle cash for e-commerce deliveries. */
class DeliveryBoardController extends Controller
{
    public function __construct(private OrderDeliveryService $delivery) {}

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $stage = $request->query('stage', 'active');
        $search = trim((string) $request->query('q'));
        $staffId = $request->query('staff_id');

        $base = Order::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('order_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))))
            ->when($staffId, fn ($q) => $q->where('assigned_person_id', $staffId));

        $counts = (clone $base)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $active = ['pending', 'admin_approved', 'assigned_delivery_man', 'order_accepted', 'product_taken'];
        $counts['active'] = collect($active)->sum(fn ($s) => (int) ($counts[$s] ?? 0));
        $counts['late'] = (clone $base)->whereIn('status', $active)->whereNotNull('expected_delivery_date')->whereDate('expected_delivery_date', '<', today())->count();
        $counts['cod'] = (clone $base)->whereHas('orderPayments', fn ($p) => $p->where('payment_method', 'cod'))->count();

        $orders = (clone $base)
            ->with(['customer', 'shippingAddress', 'assignedPerson', 'orderPayments', 'cashReceived.staff'])
            ->withCount(['orderItems', 'orderItems as installation_count' => fn ($q) => $q->where('installation', 'yes')])
            ->when($stage === 'active', fn ($q) => $q->whereIn('status', $active))
            ->when($stage === 'late', fn ($q) => $q->whereIn('status', $active)->whereNotNull('expected_delivery_date')->whereDate('expected_delivery_date', '<', today()))
            ->when($stage === 'cod', fn ($q) => $q->whereHas('orderPayments', fn ($p) => $p->where('payment_method', 'cod')))
            ->when(isset(OrderDeliveryService::STAGES[$stage]), fn ($q) => $q->where('status', $stage))
            ->orderByRaw("FIELD(status, 'product_taken','order_accepted','assigned_delivery_man','admin_approved','pending','delivered','returned','cancelled')")
            ->orderByRaw('expected_delivery_date IS NULL, expected_delivery_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $cashInHand = $stage === 'cod' ? $this->delivery->cashInHand() : collect();
        $staff = Staff::whereIn('staff_role', ['delivery_man', 'engineer'])->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'staff_role', 'status']);

        return view('crm.delivery-man.board', [
            'orders' => $orders,
            'counts' => $counts,
            'stage' => $stage,
            'stages' => OrderDeliveryService::STAGES,
            'cashInHand' => $cashInHand,
            'staff' => $staff,
            'delivery' => $this->delivery,
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $order = Order::with('customer')->findOrFail($id);
        $data = $request->validate([
            'status' => 'required|string',
            'note' => 'nullable|string|max:500',
            'expected_delivery_date' => 'nullable|date|after_or_equal:today',
        ]);

        try {
            $this->delivery->changeStatus($order, $data['status'], $data['note'] ?? null, $data['expected_delivery_date'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('success', 'Order '.$order->order_number.' is now '.OrderDeliveryService::STAGES[$order->status].'.');
    }

    /** Goods of a cancelled order that were with the delivery person are in the warehouse again. */
    public function goodsBack($id)
    {
        $order = Order::findOrFail($id);
        if ($order->status !== Order::STATUS_CANCELLED || ! \App\Services\OrderStock::giveBack($order, 'cancelled order, goods received back')) {
            return back()->withErrors(['status' => 'There are no goods to take back for this order.']);
        }

        return back()->with('success', $order->order_number.': the goods are back in stock.');
    }

    public function recordCash(Request $request, $id)
    {
        $order = Order::with(['orderPayments', 'cashReceived'])->findOrFail($id);
        $data = $request->validate(['amount' => 'required|numeric|min:0.01']);
        $staffId = $order->assigned_person_id;
        if (! $staffId) {
            return back()->withErrors(['amount' => 'No delivery person is assigned to this order.']);
        }

        try {
            $this->delivery->recordCollection($order, (float) $data['amount'], (int) $staffId);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Cash of ₹'.number_format((float) $data['amount'], 2).' recorded for '.$order->order_number.'. Settle it when the cash reaches accounts.');
    }

    public function settle(Request $request)
    {
        $data = $request->validate(['staff_id' => 'required|exists:staff,id']);
        [$count, $total] = $this->delivery->settleStaff((int) $data['staff_id']);
        if ($count === 0) {
            return back()->withErrors(['staff_id' => 'Nothing to settle for this person.']);
        }

        return back()->with('success', "Settled {$count} collection(s): ₹".number_format($total, 2).' received by accounts.');
    }
}
