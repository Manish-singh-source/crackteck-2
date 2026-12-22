<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use App\Models\ServiceRequestClosureRequest as Closure;
use App\Services\CaseClosureService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CaseClosureController extends Controller
{
    public function __construct(private readonly CaseClosureService $service)
    {
    }

    /** Tabs: pending | approved | rejected | all (requests) and cases (cancelled/closed service requests). */
    public function index(Request $request)
    {
        $tab = in_array($request->input('tab'), ['pending', 'approved', 'rejected', 'all', 'cases'], true) ? $request->input('tab') : 'pending';
        $type = in_array($request->input('type'), ['cancel', 'close'], true) ? $request->input('type') : null;
        $search = trim((string) $request->input('search'));
        $me = auth('staff_web')->user();

        $counts = Closure::select('status', DB::raw('COUNT(*) c'))->groupBy('status')->pluck('c', 'status');
        $caseCounts = ServiceRequest::whereIn('status', CaseClosureService::FINAL_STATUSES)->select('status', DB::raw('COUNT(*) c'))->groupBy('status')->pluck('c', 'status');

        $requests = $cases = null;
        if ($tab === 'cases') {
            // Cancelled / closed cases, with the approved request that authorised them (if any).
            $cases = ServiceRequest::with(['customer'])
                ->whereIn('status', CaseClosureService::FINAL_STATUSES)
                ->when($type, fn ($q, $t) => $q->where('status', $t === 'cancel' ? 'cancelled' : 'closed'))
                ->when($search, fn ($q, $s) => $q->where(fn ($w) => $w->where('request_id', 'like', "%{$s}%")
                    ->orWhereHas('customer', fn ($c) => $c->where(DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"))))
                ->latest('updated_at')
                ->paginate(25)->withQueryString();
            $approvals = Closure::with(['requester', 'decider'])
                ->whereIn('service_request_id', $cases->pluck('id'))
                ->where('status', 'approved')
                ->get()->keyBy('service_request_id');
            $cases->getCollection()->each(fn ($c) => $c->setRelation('approvedClosure', $approvals->get($c->id)));
        } else {
            $requests = Closure::with(['serviceRequest.customer', 'requester', 'decider', 'reverser'])
                ->when($tab === 'approved', fn ($q) => $q->whereIn('status', ['approved', 'reversed']))
                ->when(in_array($tab, ['pending', 'rejected'], true), fn ($q) => $q->where('status', $tab))
                ->when($type, fn ($q, $t) => $q->where('type', $t))
                ->when($search, fn ($q, $s) => $q->whereHas('serviceRequest', fn ($w) => $w->where('request_id', 'like', "%{$s}%")
                    ->orWhereHas('customer', fn ($c) => $c->where(DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"))))
                ->latest()
                ->paginate(25)->withQueryString();
        }

        return view('crm.case-closure.index', [
            'tab' => $tab,
            'type' => $type,
            'search' => $search,
            'counts' => $counts,
            'caseCounts' => $caseCounts,
            'requests' => $requests,
            'cases' => $cases,
            'isApprover' => $this->service->isApprover($me),
            'approvers' => $this->service->approvers(),
            'me' => $me,
            'service' => $this->service,
            'openCases' => ServiceRequest::with('customer:id,first_name,last_name,phone')
                ->whereNotIn('status', CaseClosureService::FINAL_STATUSES)
                ->whereDoesntHave('closureRequests', fn ($q) => $q->where('status', 'pending'))
                ->latest()->limit(500)
                ->get(['id', 'request_id', 'service_type', 'status', 'customer_id', 'created_at']),
            'prefill' => $request->integer('service_request_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $type = $request->input('type');
        $data = $request->validate([
            'service_request_id' => ['required', 'exists:service_requests,id'],
            'type' => ['required', 'in:cancel,close'],
            'reason_category' => ['required', Rule::in(array_keys(config("case_closure.{$type}_reasons", [])))],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['reason.min' => 'Please describe the reason in a little more detail (at least 10 characters).']);

        $closure = $this->service->raise(
            ServiceRequest::findOrFail($data['service_request_id']),
            $data['type'], $data['reason_category'], $data['reason'],
            auth('staff_web')->user(),
        );

        return redirect()->route('case-closure.index', ['tab' => 'pending'])
            ->with('success', "{$closure->type_label} request raised for case #{$closure->serviceRequest->request_id}. It is waiting for approval.");
    }

    public function approve(Request $request, Closure $closure)
    {
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:2000']]);

        return $this->decide(fn () => $this->service->approve($closure, auth('staff_web')->user(), $data['remarks'] ?? null),
            "Approved. Case #{$closure->serviceRequest->request_id} is now ".$closure->target_status.'.');
    }

    public function reject(Request $request, Closure $closure)
    {
        $data = $request->validate(['remarks' => ['required', 'string', 'max:2000']], ['remarks.required' => 'Please give a reason for rejecting.']);

        return $this->decide(fn () => $this->service->reject($closure, auth('staff_web')->user(), $data['remarks']), 'Request rejected.');
    }

    public function withdraw(Closure $closure)
    {
        return $this->decide(fn () => $this->service->withdraw($closure, auth('staff_web')->user()), 'Request withdrawn.');
    }

    public function reopen(Request $request, Closure $closure)
    {
        $data = $request->validate(['remarks' => ['required', 'string', 'max:2000']], ['remarks.required' => 'Please give a reason for reopening.']);

        return $this->decide(fn () => $this->service->reopen($closure, auth('staff_web')->user(), $data['remarks']),
            "Case #{$closure->serviceRequest->request_id} reopened.", 'cases');
    }

    private function decide(callable $action, string $message, ?string $tab = null)
    {
        try {
            $action();
        } catch (AuthorizationException $e) {
            return back()->with('error', $e->getMessage())->withErrors(['authorization' => $e->getMessage()]);
        }

        return redirect()->route('case-closure.index', array_filter(['tab' => $tab ?? request('tab')]))->with('success', $message);
    }
}
