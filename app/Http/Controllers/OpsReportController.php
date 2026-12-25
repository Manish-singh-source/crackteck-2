<?php

namespace App\Http\Controllers;

use App\Services\SalesHandoverService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Round 5: row 217 sales handovers, row 226 customer rating report, row 227 penalties + penalty report. */
class OpsReportController extends Controller
{
    /* ----------------------------------------------------------------------- 217 handovers */

    public function handovers(Request $request)
    {
        $status = $request->input('status');
        $rows = DB::table('sales_handovers as h')
            ->leftJoin('customers as c', 'c.id', '=', 'h.customer_id')
            ->leftJoin('staff as s', 's.id', '=', 'h.sales_staff_id')
            ->leftJoin('staff as o', 'o.id', '=', 'h.ops_staff_id')
            ->leftJoin('quotations as q', 'q.id', '=', 'h.quotation_id')
            ->when($status, fn ($q) => $q->where('h.status', $status), fn ($q) => $q->whereNotIn('h.status', ['completed', 'cancelled']))
            ->orderByRaw("FIELD(h.status, 'pending', 'acknowledged', 'in_progress', 'completed', 'cancelled')")->orderBy('h.target_date')
            ->get(['h.*', 'c.first_name', 'c.last_name', 'c.phone', 's.first_name as s_first', 's.last_name as s_last', 'o.first_name as o_first', 'o.last_name as o_last', 'q.quote_number']);
        $counts = DB::table('sales_handovers')->select('status', DB::raw('COUNT(*) n'))->groupBy('status')->pluck('n', 'status');
        $staff = DB::table('staff')->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);
        $customers = DB::table('customers')->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone']);
        $quotes = DB::table('quotations')->where('status', 'accepted')->whereNotIn('id', DB::table('sales_handovers')->whereNotNull('quotation_id')->pluck('quotation_id'))->get(['id', 'quote_number', 'total_amount']);

        return view('crm.handovers.index', compact('rows', 'counts', 'staff', 'customers', 'status', 'quotes'));
    }

    public function storeHandover(Request $request, SalesHandoverService $svc)
    {
        $data = $request->validate([
            'quotation_id' => ['nullable', \Illuminate\Validation\Rule::exists('quotations', 'id')->where('status', 'accepted'), 'unique:sales_handovers,quotation_id'],
            'customer_id' => 'required_without:quotation_id|nullable|exists:customers,id',
            'handover_type' => 'required|in:amc,product,service',
            'scope' => 'required_without:quotation_id|nullable|string|max:3000',
            'customer_expectations' => 'nullable|string|max:2000',
            'target_date' => 'nullable|date|after_or_equal:today',
            'ops_staff_id' => 'nullable|exists:staff,id',
        ]);
        if (! empty($data['quotation_id'])) {
            $h = $svc->fromQuotation(\App\Models\Quotation::findOrFail($data['quotation_id']));
            DB::table('sales_handovers')->where('id', $h->id)->update(array_filter([
                'handover_type' => $data['handover_type'], 'ops_staff_id' => $data['ops_staff_id'] ?? null, 'target_date' => $data['target_date'] ?? null,
                'customer_expectations' => $data['customer_expectations'] ?? null,
            ]) + ['updated_at' => now()]);
        } else {
            $h = $svc->create($data + ['sales_staff_id' => auth('staff_web')->id()]);
        }

        return redirect()->route('handovers.index')->with('success', "Handover {$h->handover_number} created.");
    }

    public function updateHandover(Request $request, $id)
    {
        $h = DB::table('sales_handovers')->find($id);
        abort_unless($h, 404);
        if (in_array($h->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['step' => "This handover is already {$h->status} and cannot be changed."]);
        }
        $data = $request->validate([
            'step' => 'required|in:acknowledge,start,complete,cancel,save',
            'ops_staff_id' => 'nullable|exists:staff,id',
            'ops_reference' => 'nullable|string|max:100',
            'ops_notes' => 'nullable|string|max:3000',
            'done' => 'nullable|array',
        ]);
        $checklist = collect(json_decode((string) $h->checklist, true) ?: [])->values()
            ->map(fn ($c, $i) => ['item' => $c['item'], 'done' => in_array((string) $i, (array) ($data['done'] ?? []), true)])->all();
        $update = ['checklist' => json_encode($checklist), 'ops_reference' => $data['ops_reference'] ?? $h->ops_reference,
            'ops_notes' => $data['ops_notes'] ?? $h->ops_notes, 'ops_staff_id' => $data['ops_staff_id'] ?? $h->ops_staff_id, 'updated_at' => now()];

        $flow = ['acknowledge' => [['pending'], 'acknowledged'], 'start' => [['pending', 'acknowledged'], 'in_progress'], 'complete' => [['acknowledged', 'in_progress'], 'completed'], 'cancel' => [['pending', 'acknowledged', 'in_progress'], 'cancelled']];
        if (isset($flow[$data['step']])) {
            [$from, $to] = $flow[$data['step']];
            if (! in_array($h->status, $from, true)) {
                throw ValidationException::withMessages(['step' => "A {$h->status} handover cannot be moved to {$to}."]);
            }
            if ($to === 'completed' && collect($checklist)->contains('done', false)) {
                throw ValidationException::withMessages(['step' => 'Tick every checklist item before completing the handover.']);
            }
            if ($to === 'cancelled' && blank($data['ops_notes'])) {
                throw ValidationException::withMessages(['ops_notes' => 'Say why the handover is cancelled.']);
            }
            if (in_array($to, ['acknowledged', 'in_progress'], true) && ! $update['ops_staff_id']) {
                $update['ops_staff_id'] = auth('staff_web')->id();
            }
            $update['status'] = $to;
            $update['acknowledged_at'] = $h->acknowledged_at ?? (in_array($to, ['acknowledged', 'in_progress', 'completed'], true) ? now() : null);
            $update['completed_at'] = $to === 'completed' ? now() : $h->completed_at;
        }
        DB::table('sales_handovers')->where('id', $id)->update($update);

        if (isset($update['status']) && $h->sales_staff_id && $h->sales_staff_id != auth('staff_web')->id()) {
            \App\Services\StaffAlert::send('Handover '.$update['status'], "{$h->handover_number} is now {$update['status']}.", 'sales', 'handovers.index', ['status' => $update['status']], [(int) $h->sales_staff_id]);
        }

        return back()->with('success', "Handover {$h->handover_number} ".($update['status'] ?? 'saved').'.');
    }

    /* ------------------------------------------------------------------ 226 rating report */

    public function ratingReport(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->subMonths(6)->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();

        // The engineer of a rated case = the active (else latest) assignment of that service request.
        $engineer = DB::table('assigned_engineers as ae')->select('ae.service_request_id', DB::raw('SUBSTRING_INDEX(GROUP_CONCAT(ae.engineer_id ORDER BY ae.status = "active" DESC, ae.id DESC), ",", 1) engineer_id'))
            ->whereNull('ae.deleted_at')->groupBy('ae.service_request_id');
        $rows = DB::table('feedback as f')
            ->leftJoin('customers as c', 'c.id', '=', 'f.customer_id')
            ->leftJoin('service_requests as sr', 'sr.id', '=', 'f.service_id')
            ->leftJoinSub($engineer, 'e', 'e.service_request_id', '=', 'sr.id')
            // Remote-support cases have no field assignment: the remote engineer handled them.
            ->leftJoinSub(DB::table('remote_support_jobs')->whereNull('deleted_at')->select('service_request_id', DB::raw('MAX(staff_id) staff_id'))->groupBy('service_request_id'), 'rj', 'rj.service_request_id', '=', 'sr.id')
            ->leftJoin('staff as s', 's.id', '=', DB::raw('COALESCE(e.engineer_id, rj.staff_id)'))
            ->leftJoin('customer_complaints as cc', fn ($j) => $j->on('cc.feedback_id', '=', 'f.id')->whereNull('cc.deleted_at'))
            ->whereBetween('f.created_at', [$from, $to])
            ->when($request->filled('engineer_id'), fn ($q) => $q->whereRaw('COALESCE(e.engineer_id, rj.staff_id) = ?', [(int) $request->input('engineer_id')]))
            ->when($request->filled('service_type'), fn ($q) => $q->where('f.service_type', $request->input('service_type')))
            ->orderByDesc('f.created_at')
            ->get(['f.*', 'c.first_name', 'c.last_name', 'sr.request_id', DB::raw('COALESCE(e.engineer_id, rj.staff_id) engineer_id'), 's.first_name as e_first', 's.last_name as e_last', 'cc.complaint_no', 'cc.id as complaint_id']);

        if ($request->input('export') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Date', 'Case', 'Service', 'Customer', 'Engineer', 'Rating', 'Comments', 'Source', 'Complaint']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r->created_at, $r->request_id, $r->service_type, trim("{$r->first_name} {$r->last_name}"), trim("{$r->e_first} {$r->e_last}"), $r->rating, $r->comments, $r->source, $r->complaint_no]);
                }
                fclose($out);
            }, 'customer-ratings.csv', ['Content-Type' => 'text/csv']);
        }

        $avg = $rows->count() ? round($rows->avg('rating'), 2) : null;
        $dist = collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [$s => $rows->where('rating', $s)->count()]);
        $csat = $rows->count() ? round($rows->where('rating', '>=', 4)->count() * 100 / $rows->count(), 1) : null;
        $byEngineer = $rows->groupBy(fn ($r) => $r->engineer_id ?: 0)->map(fn ($g) => [
            'name' => trim($g->first()->e_first.' '.$g->first()->e_last) ?: 'Not assigned',
            'count' => $g->count(), 'avg' => round($g->avg('rating'), 2), 'low' => $g->where('rating', '<=', 2)->count(),
        ])->sortByDesc('avg');
        $byMonth = $rows->groupBy(fn ($r) => Carbon::parse($r->created_at)->format('Y-m'))->sortKeys()
            ->map(fn ($g, $m) => ['month' => Carbon::parse($m.'-01')->format('M Y'), 'count' => $g->count(), 'avg' => round($g->avg('rating'), 2)]);
        $low = $rows->where('rating', '<=', 2);
        $engineers = DB::table('staff')->where('staff_role', 'engineer')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);

        return view('crm.reports.ratings', compact('rows', 'avg', 'dist', 'csat', 'byEngineer', 'byMonth', 'low', 'engineers', 'from', 'to'));
    }

    /* -------------------------------------------------------------------- 227 penalties */

    public const PENALTY_REASONS = [
        'late_visit' => 'Late for visit / missed slot',
        'sla_breach' => 'SLA breached',
        'repeat_complaint' => 'Repeat complaint on same issue',
        'low_rating' => 'Low customer rating',
        'misconduct' => 'Misconduct / process violation',
        'lost_part' => 'Part or tool lost / damaged',
        'cash_short' => 'Cash on delivery short',
        'other' => 'Other',
    ];

    public function penalties(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfMonth()->subMonths(2);
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        $rows = DB::table('staff_penalties as p')->join('staff as s', 's.id', '=', 'p.staff_id')
            ->leftJoin('service_requests as sr', 'sr.id', '=', 'p.service_request_id')
            ->leftJoin('customer_complaints as cc', 'cc.id', '=', 'p.complaint_id')
            ->leftJoin('staff as c', 'c.id', '=', 'p.created_by')
            ->leftJoin('staff as w', 'w.id', '=', 'p.waived_by')
            ->whereBetween('p.penalty_date', [$from->toDateString(), $to->toDateString()])
            ->when($request->filled('staff_id'), fn ($q) => $q->where('p.staff_id', $request->input('staff_id')))
            ->when($request->filled('reason_type'), fn ($q) => $q->where('p.reason_type', $request->input('reason_type')))
            ->when($request->filled('status'), fn ($q) => $q->where('p.status', $request->input('status')))
            ->orderByDesc('p.penalty_date')->orderByDesc('p.id')
            ->get(['p.*', 's.first_name', 's.last_name', 's.staff_role', 'sr.request_id', 'cc.complaint_no', 'c.first_name as c_first', 'w.first_name as w_first']);

        if ($request->input('export') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Date', 'Staff', 'Reason', 'Case', 'Complaint', 'Amount', 'Status', 'Notes', 'Waive reason']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r->penalty_date, trim("{$r->first_name} {$r->last_name}"), self::PENALTY_REASONS[$r->reason_type] ?? $r->reason_type, $r->request_id, $r->complaint_no, $r->amount, $r->status, $r->notes, $r->waive_reason]);
                }
                fclose($out);
            }, 'penalties.csv', ['Content-Type' => 'text/csv']);
        }

        $applied = $rows->where('status', 'applied');
        $byStaff = $rows->groupBy('staff_id')->map(fn ($g) => ['name' => trim($g->first()->first_name.' '.$g->first()->last_name), 'role' => $g->first()->staff_role,
            'count' => $g->where('status', 'applied')->count(), 'amount' => $g->where('status', 'applied')->sum('amount'), 'waived' => $g->where('status', 'waived')->sum('amount')])->sortByDesc('amount');
        $byReason = $applied->groupBy('reason_type')->map(fn ($g) => ['count' => $g->count(), 'amount' => $g->sum('amount')])->sortByDesc('amount');
        $staff = DB::table('staff')->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);
        $cases = DB::table('service_requests')->whereNull('deleted_at')->orderByDesc('id')->limit(200)->get(['id', 'request_id']);
        $complaints = DB::table('customer_complaints')->whereNull('deleted_at')->orderByDesc('id')->limit(200)->get(['id', 'complaint_no', 'subject']);
        $reasons = self::PENALTY_REASONS;

        return view('crm.penalties.index', compact('rows', 'applied', 'byStaff', 'byReason', 'staff', 'cases', 'complaints', 'reasons', 'from', 'to'));
    }

    public function storePenalty(Request $request)
    {
        $data = $request->validate([
            'staff_id' => 'required|exists:staff,id',
            'penalty_date' => 'required|date|before_or_equal:today',
            'reason_type' => 'required|in:'.implode(',', array_keys(self::PENALTY_REASONS)),
            'service_request_id' => 'nullable|exists:service_requests,id',
            'complaint_id' => 'nullable|exists:customer_complaints,id',
            'amount' => 'required|numeric|min:1|max:100000',
            'notes' => 'required|string|min:5|max:1000',
        ]);
        if ((int) $data['staff_id'] === (int) auth('staff_web')->id()) {
            return back()->withErrors(['staff_id' => 'You cannot record a penalty against yourself.'])->withInput();
        }
        $id = DB::table('staff_penalties')->insertGetId($data + ['status' => 'applied', 'created_by' => auth('staff_web')->id(), 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\StaffAlert::send('Penalty recorded', '₹'.number_format($data['amount'], 2).' – '.self::PENALTY_REASONS[$data['reason_type']].'. '.$data['notes'], 'hr', 'penalties.index', [], [(int) $data['staff_id']]);

        return back()->with('success', 'Penalty of ₹'.number_format($data['amount'], 2).' recorded (#'.$id.').');
    }

    public function waivePenalty(Request $request, $id)
    {
        $p = DB::table('staff_penalties')->find($id);
        abort_unless($p, 404);
        $data = $request->validate(['waive_reason' => 'required|string|min:5|max:500']);
        if ($p->status !== 'applied') {
            return back()->withErrors(['waive_reason' => 'This penalty is already waived.']);
        }
        $me = (int) auth('staff_web')->id();
        if (($p->created_by == $me || $p->staff_id == $me) && ! \App\Support\PanelPermission::isSuperAdmin(auth('staff_web')->user())) {
            return back()->withErrors(['waive_reason' => 'A penalty must be waived by someone other than the person who recorded it or received it.']);
        }
        DB::table('staff_penalties')->where('id', $id)->update(['status' => 'waived', 'waive_reason' => $data['waive_reason'], 'waived_by' => $me, 'waived_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Penalty waived.');
    }
}
