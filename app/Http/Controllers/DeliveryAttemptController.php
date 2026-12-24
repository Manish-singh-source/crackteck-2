<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\DeliveryAttemptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Rows 136-137 (proof shown), 141 (failed delivery report), 142 (reschedule), 143 (return approval). */
class DeliveryAttemptController extends Controller
{
    public function __construct(private DeliveryAttemptService $attempts) {}

    /** Office records a failed attempt (e.g. the delivery person phoned in). */
    public function attempt(Request $request, $orderId)
    {
        $order = Order::findOrFail($orderId);
        $data = $request->validate([
            'reason' => 'required|in:'.implode(',', array_keys(DeliveryAttemptService::REASONS)),
            'notes' => 'required_if:reason,other|nullable|string|max:1000',
            'next_step' => 'required|in:reschedule,return',
            'rescheduled_to' => 'required_if:next_step,reschedule|nullable|date|after:today|before:+31 days',
        ]);
        $data['action'] = $data['next_step'];
        $attempt = $this->attempts->recordFailure($order, $order->assigned_person_id ? (int) $order->assigned_person_id : null, 'web', $data);

        return back()->with('success', $attempt->status === 'rescheduled'
            ? 'Failed attempt recorded; delivery rescheduled to '.\Carbon\Carbon::parse($attempt->rescheduled_to)->format('d M Y').'.'
            : 'Failed attempt recorded; the return to warehouse is waiting for approval.');
    }

    public function review(Request $request, $attemptId)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'review_note' => 'nullable|string|max:500']);
        $staffId = (int) auth('staff_web')->id();
        $attempt = DB::table('order_delivery_attempts')->find($attemptId);
        abort_unless($attempt, 404);
        if ($attempt->staff_id && (int) $attempt->staff_id === $staffId && ! \App\Support\PanelPermission::isSuperAdmin(auth('staff_web')->user())) {
            return back()->withErrors(['decision' => 'The person who asked for the return cannot approve it.']);
        }
        $this->attempts->review((int) $attemptId, $data['decision'], $data['review_note'] ?? null, $staffId);

        return back()->with('success', $data['decision'] === 'approve'
            ? 'Return approved: the package is back in stock and the order waits for a new delivery assignment.'
            : 'Return rejected; the delivery person has been told to try again.');
    }

    /** Printable proof of delivery. */
    public function proof($orderId)
    {
        $order = Order::with(['customer', 'shippingAddress', 'orderItems', 'assignedPerson'])->findOrFail($orderId);
        $attempts = $this->list()->where('a.order_id', $order->id)->orderBy('a.attempted_at')->get();

        return view('e-commerce.order.delivery-proof', compact('order', 'attempts'));
    }

    public function failedReport(Request $request)
    {
        $from = $request->filled('from') ? \Carbon\Carbon::parse($request->input('from'))->startOfDay() : now()->subDays(30)->startOfDay();
        $to = $request->filled('to') ? \Carbon\Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        $status = $request->input('status');

        $q = $this->list()->whereBetween('a.attempted_at', [$from, $to])
            ->when($status, fn ($q) => $q->where('a.status', $status))
            ->when($request->filled('staff_id'), fn ($q) => $q->where('a.staff_id', $request->input('staff_id')))
            ->when($request->filled('reason'), fn ($q) => $q->where('a.reason', $request->input('reason')));
        $rows = (clone $q)->orderByDesc('a.attempted_at')->get();
        $pending = $this->list()->where('a.status', 'return_requested')->orderBy('a.attempted_at')->get();

        if ($request->input('export') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Date', 'Order', 'Customer', 'Delivery person', 'Reason', 'Notes', 'Outcome', 'Rescheduled to', 'Reviewed by', 'Review note']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r->attempted_at, $r->order_number, trim("{$r->c_first} {$r->c_last}"), trim("{$r->s_first} {$r->s_last}"), DeliveryAttemptService::REASONS[$r->reason] ?? $r->reason, $r->notes, $r->status, $r->rescheduled_to, trim("{$r->r_first} {$r->r_last}"), $r->review_note]);
                }
                fclose($out);
            }, 'failed-deliveries.csv', ['Content-Type' => 'text/csv']);
        }

        $byReason = $rows->groupBy('reason')->map->count()->sortDesc();
        $byStaff = $rows->groupBy(fn ($r) => trim("{$r->s_first} {$r->s_last}") ?: 'Unknown')->map->count()->sortDesc();
        $delivered = Order::whereBetween('delivered_at', [$from, $to])->count();
        $ordersFailed = $rows->pluck('order_id')->unique()->count();
        $staff = DB::table('staff')->whereIn('staff_role', ['delivery_man', 'engineer'])->orderBy('first_name')->get(['id', 'first_name', 'last_name']);

        return view('crm.delivery-man.failed-report', compact('rows', 'pending', 'byReason', 'byStaff', 'delivered', 'ordersFailed', 'from', 'to', 'status', 'staff'));
    }

    private function list()
    {
        return DB::table('order_delivery_attempts as a')
            ->join('orders as o', 'o.id', '=', 'a.order_id')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('staff as s', 's.id', '=', 'a.staff_id')
            ->leftJoin('staff as r', 'r.id', '=', 'a.reviewed_by')
            ->select('a.*', 'o.order_number', 'o.status as order_status', 'o.total_amount', 'c.first_name as c_first', 'c.last_name as c_last', 'c.phone as c_phone',
                's.first_name as s_first', 's.last_name as s_last', 'r.first_name as r_first', 'r.last_name as r_last');
    }
}
