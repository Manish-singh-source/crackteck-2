<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerComplaint;
use App\Models\Feedback;
use App\Models\ServiceRequest;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use App\Services\ComplaintEscalationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerComplaintController extends Controller
{
    private const NO_ACCESS = 'This staff member cannot open complaints. Give their role the "Complaints View" permission first.';

    public function index(Request $request)
    {
        $filters = $request->only('status', 'priority', 'category', 'assigned_to', 'search', 'escalated');

        $query = CustomerComplaint::with(['customer', 'assignee', 'updates'])
            ->when($filters['status'] ?? null, fn ($q, $v) => match ($v) {
                'active' => $q->whereIn('status', CustomerComplaint::OPEN_STATUSES),
                'open' => $q->whereIn('status', ['open', 'reopened']), // same as the "Open" box
                default => $q->where('status', $v),
            })
            ->when($filters['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['escalated'] ?? null, fn ($q) => $q->where('escalation_level', '>', 0))
            ->when($filters['assigned_to'] ?? null, fn ($q, $v) => $v === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', $v))
            ->when($filters['search'] ?? null, function ($q, $v) {
                $q->where(function ($w) use ($v) {
                    $w->where('complaint_no', 'like', "%{$v}%")
                        ->orWhere('subject', 'like', "%{$v}%")
                        ->orWhereHas('customer', fn ($c) => $c->where(DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%"));
                });
            });

        $complaints = $query->orderByRaw("FIELD(status, 'open', 'reopened', 'in_progress', 'on_hold', 'resolved', 'closed')")
            ->orderByRaw("FIELD(priority, 'critical', 'high', 'medium', 'low')")
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $counts = CustomerComplaint::select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status');

        // Average time to resolve, in hours.
        $avgHours = CustomerComplaint::whereNotNull('resolved_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) / 60 as h')->value('h');

        return view('crm.complaints.index', [
            'complaints' => $complaints,
            'counts' => $counts,
            'avgResolutionHours' => $avgHours !== null ? round((float) $avgHours, 1) : null,
            'filters' => $filters,
            'staff' => $this->staffOptions(),
        ]);
    }

    public function create(Request $request)
    {
        $feedback = $request->filled('feedback_id') ? Feedback::with('customer')->find($request->input('feedback_id')) : null;

        return view('crm.complaints.form', [
            'complaint' => new CustomerComplaint([
                'customer_id' => $feedback?->customer_id ?? $request->input('customer_id'),
                'service_request_id' => $feedback?->service_id,
                'feedback_id' => $feedback?->id,
                'source' => $feedback ? 'feedback' : 'phone',
                'subject' => $feedback ? "Low rating ({$feedback->rating}/5) on service feedback" : null,
                'description' => $feedback?->comments,
                'priority' => $feedback && $feedback->rating <= 2 ? 'high' : 'medium',
                'category' => 'service',
            ]),
            'customers' => $this->customerOptions(),
            'staff' => $this->staffOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = auth('staff_web')->id();
        $data['status'] = 'open';

        // Two people registering at the same moment must not get the same complaint number.
        $complaint = Cache::lock('complaint-number', 10)->block(5, fn () => DB::transaction(function () use ($data) {
            $complaint = CustomerComplaint::create($data);
            $this->log($complaint, 'created', null, 'open', 'Complaint registered.');
            if ($complaint->assigned_to) {
                $this->log($complaint, 'assignment', null, null, 'Assigned to '.$this->staffName($complaint->assigned_to).'.');
            }
            if ($complaint->feedback_id) {
                Feedback::whereKey($complaint->feedback_id)->update(['review_status' => 'actioned', 'reviewed_by' => auth('staff_web')->id(), 'reviewed_at' => now()]);
            }

            return $complaint;
        }));

        $this->notifyAssignee($complaint);

        return redirect()->route('complaints.show', $complaint)->with('success', "Complaint {$complaint->complaint_no} registered.");
    }

    public function show(CustomerComplaint $complaint)
    {
        $complaint->load(['customer', 'serviceRequest', 'feedback', 'assignee', 'resolver', 'creator', 'escalatedTo', 'updates.staff']);
        $escalation = app(ComplaintEscalationService::class);

        return view('crm.complaints.show', [
            'complaint' => $complaint,
            'canEscalate' => $escalation->canEscalate($complaint),
            'escalationTarget' => $escalation->canEscalate($complaint) ? $escalation->defaultTarget($complaint) : null,
            'staff' => $this->staffOptions($complaint),
            'otherComplaints' => CustomerComplaint::where('customer_id', $complaint->customer_id)->whereKeyNot($complaint->id)->latest()->limit(5)->get(),
        ]);
    }

    public function edit(CustomerComplaint $complaint)
    {
        return view('crm.complaints.form', [
            'complaint' => $complaint,
            'customers' => $this->customerOptions(),
            'staff' => $this->staffOptions($complaint),
        ]);
    }

    /** Edit the complaint details (not the status; that is done from the view page). */
    public function update(Request $request, CustomerComplaint $complaint)
    {
        $data = $this->validated($request, $complaint);
        $oldAssignee = $complaint->assigned_to;

        DB::transaction(function () use ($complaint, $data, $oldAssignee) {
            $complaint->update($data);
            $this->log($complaint, 'note', null, null, 'Complaint details edited.');
            if ((int) $oldAssignee !== (int) $complaint->assigned_to) {
                $this->log($complaint, 'assignment', null, null, $complaint->assigned_to ? 'Assigned to '.$this->staffName($complaint->assigned_to).'.' : 'Unassigned.');
            }
        });

        if ((int) $oldAssignee !== (int) $complaint->assigned_to) {
            $this->notifyAssignee($complaint);
        }

        return redirect()->route('complaints.show', $complaint)->with('success', 'Complaint updated.');
    }

    /** Status change / assignment / resolution / note, from the view page. */
    public function progress(Request $request, CustomerComplaint $complaint)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys($complaint->nextStatuses()))],
            'assigned_to' => ['nullable', Rule::in($this->staffOptions($complaint)->pluck('id'))],
            'resolution_details' => [Rule::requiredIf(fn () => in_array($request->input('status'), ['resolved', 'closed'], true) && ! $complaint->resolution_details), 'nullable', 'string', 'max:5000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'resolution_details.required' => 'Please describe how the complaint was resolved.',
            'status.in' => $complaint->isOpen() ? 'Only a resolved or closed complaint can be reopened.' : 'This complaint is finished. Reopen it first.',
            'assigned_to.in' => self::NO_ACCESS,
        ]);

        // A reopened complaint needs a new resolution; the old one stays in the timeline.
        $reopening = $data['status'] === 'reopened' && ! $complaint->isOpen();
        if ($reopening) {
            unset($data['resolution_details']);
        }

        $me = auth('staff_web')->id();
        $oldStatus = $complaint->status;
        $oldAssignee = $complaint->assigned_to;
        $assignmentChanged = (int) $oldAssignee !== (int) ($data['assigned_to'] ?? 0);

        DB::transaction(function () use ($complaint, $data, $me, $oldStatus, $assignmentChanged, $reopening) {
            if ($reopening) {
                $complaint->resolution_details = null;
            }
            $complaint->assigned_to = $data['assigned_to'] ?? null;
            $complaint->status = $data['status'];

            if (! empty($data['resolution_details']) && $data['resolution_details'] !== $complaint->resolution_details) {
                $complaint->resolution_details = $data['resolution_details'];
                $this->log($complaint, 'resolution', null, null, $data['resolution_details']);
            }

            if ($data['status'] === 'resolved' && $oldStatus !== 'resolved') {
                $complaint->resolved_at = now();
                $complaint->resolved_by = $me;
            }
            if ($data['status'] === 'closed' && $oldStatus !== 'closed') {
                $complaint->closed_at = now();
                $complaint->resolved_at ??= now();
                $complaint->resolved_by ??= $me;
            }
            if (in_array($data['status'], CustomerComplaint::OPEN_STATUSES, true)) {
                $complaint->resolved_at = null;
                $complaint->resolved_by = null;
                $complaint->closed_at = null;
            }
            $complaint->save();

            if ($oldStatus !== $data['status']) {
                $this->log($complaint, 'status_change', $oldStatus, $data['status'], $data['note'] ?? null);
            } elseif (! empty($data['note'])) {
                $this->log($complaint, 'note', null, null, $data['note']);
            }
            if ($assignmentChanged) {
                $this->log($complaint, 'assignment', null, null, $complaint->assigned_to ? 'Assigned to '.$this->staffName($complaint->assigned_to).'.' : 'Unassigned.');
            }
        });

        if ($assignmentChanged) {
            $this->notifyAssignee($complaint);
        }
        if ($oldStatus !== $complaint->status) {
            \App\Services\CustomerNotifier::send($complaint->customer_id, 'Complaint '.$complaint->complaint_no, 'Status: '.CustomerComplaint::STATUSES[$complaint->status].'.', 'complaint', ['complaint_id' => $complaint->id]);
        }

        return redirect()->route('complaints.show', $complaint)->with('success', 'Complaint updated.');
    }

    /** Escalate to the next level (supervisor -> manager -> management). */
    public function escalate(Request $request, CustomerComplaint $complaint, ComplaintEscalationService $service)
    {
        if (! $service->canEscalate($complaint)) {
            return back()->withErrors(['escalation' => $complaint->isOpen() ? 'This complaint is already at the highest escalation level.' : 'Only open complaints can be escalated.']);
        }

        $data = $request->validate([
            'escalated_to' => ['nullable', Rule::in(CustomerComplaint::handlers()->pluck('id'))],
            'escalation_reason' => ['required', 'string', 'max:1000'],
        ], ['escalation_reason.required' => 'Please give the reason for escalating.', 'escalated_to.in' => self::NO_ACCESS]);

        $service->escalate($complaint, isset($data['escalated_to']) ? Staff::find($data['escalated_to']) : null, $data['escalation_reason'], auth('staff_web')->id());
        $request->attributes->set('crm_notified', true);

        return redirect()->route('complaints.show', $complaint)->with('success', "Complaint {$complaint->complaint_no} escalated to level {$complaint->escalation_level}.");
    }

    public function destroy(CustomerComplaint $complaint)
    {
        $complaint->delete();

        return redirect()->route('complaints.index')->with('success', "Complaint {$complaint->complaint_no} deleted.");
    }

    /** JSON: a customer's service requests, for the form's dropdown. */
    public function customerServices(Customer $customer)
    {
        return response()->json(
            ServiceRequest::where('customer_id', $customer->id)->latest()->limit(50)
                ->get(['id', 'request_id', 'service_type', 'status', 'created_at'])
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'label' => '#'.$s->request_id.' · '.ucwords(str_replace('_', ' ', (string) $s->service_type)).' · '.ucwords(str_replace('_', ' ', (string) $s->status)).' · '.$s->created_at?->format('d M Y'),
                ])
        );
    }

    private function validated(Request $request, ?CustomerComplaint $complaint = null): array
    {
        return $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'service_request_id' => ['nullable', Rule::exists('service_requests', 'id')->where('customer_id', $request->input('customer_id'))],
            'feedback_id' => ['nullable', Rule::exists('feedback', 'id')->where('customer_id', $request->input('customer_id'))],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'category' => ['required', Rule::in(array_keys(CustomerComplaint::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(CustomerComplaint::PRIORITIES))],
            'source' => ['required', Rule::in(array_keys(CustomerComplaint::SOURCES))],
            'assigned_to' => ['nullable', Rule::in($this->staffOptions($complaint)->pluck('id'))],
        ], [
            'service_request_id.exists' => 'The selected service request does not belong to this customer.',
            'feedback_id.exists' => 'The feedback was given by another customer. Choose that customer, or start a new complaint without the feedback.',
            'assigned_to.in' => self::NO_ACCESS,
        ]);
    }

    private function log(CustomerComplaint $complaint, string $type, ?string $from, ?string $to, ?string $note): void
    {
        $complaint->updates()->create([
            'staff_id' => auth('staff_web')->id(),
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);
    }

    /** Bell notification to the staff member the complaint was assigned to. */
    private function notifyAssignee(CustomerComplaint $complaint): void
    {
        if (! $complaint->assigned_to || (int) $complaint->assigned_to === (int) auth('staff_web')->id()) {
            return;
        }

        try {
            Staff::find($complaint->assigned_to)?->notify(new CrmActivityNotification([
                'title' => 'Complaint Assigned',
                'message' => "Complaint {$complaint->complaint_no} ({$complaint->subject}) has been assigned to you. Priority: ".CustomerComplaint::PRIORITIES[$complaint->priority].'.',
                'category' => 'complaint',
                'route_name' => 'complaints.show',
                'url' => route('complaints.show', $complaint),
                'created_at' => now()->toIso8601String(),
            ]));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function staffName(?int $id): string
    {
        $s = $id ? Staff::find($id, ['first_name', 'last_name']) : null;

        return $s ? trim($s->first_name.' '.$s->last_name) : 'Unknown';
    }

    /** Staff who can handle complaints, plus whoever has this one now (so saving does not unassign them). */
    private function staffOptions(?CustomerComplaint $complaint = null)
    {
        $staff = CustomerComplaint::handlers();
        if ($complaint?->assignee && ! $staff->contains('id', $complaint->assigned_to)) {
            $staff->push($complaint->assignee);
        }

        return $staff;
    }

    private function customerOptions()
    {
        return Customer::query()->orderBy('first_name')->get(['id', 'customer_code', 'first_name', 'last_name', 'phone']);
    }
}
