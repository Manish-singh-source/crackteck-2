<?php

namespace App\Http\Controllers;

use App\Helpers\FileUpload;
use App\Models\AmcScheduleMeeting;
use App\Models\AssignedEngineer;
use App\Models\AssignmentWorkflow;
use App\Models\FieldIssue;
use App\Models\JobAssignment;
use App\Models\RemoteSupportDiagnosis;
use App\Models\RemoteSupportJob;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Services\StaffAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AssignedJobController extends Controller
{
    //
    /** Job statuses grouped for pending-issue tracking. */
    private const GROUPS = [
        'pending' => ['pending', 'assigned_remote_support', 'in_progress', 'escalated', 'unresolved'],
        'escalated' => ['escalated'],
        'unresolved' => ['unresolved'],
        'resolved' => ['resolved'],
    ];

    public function index(Request $request)
    {
        $filter = array_key_exists($request->query('filter'), self::GROUPS) ? $request->query('filter') : null;

        $jobs = RemoteSupportJob::with('serviceRequest.customer', 'engineer')
            ->when($filter, fn ($query) => $query->whereIn('status', self::GROUPS[$filter]))
            ->orderBy('assigned_at')
            ->get();

        $byStatus = RemoteSupportJob::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts = collect(self::GROUPS)->map(fn ($statuses) => (int) $byStatus->only($statuses)->sum());
        $total = (int) $byStatus->sum();

        return view('/crm/assigned-jobs/index', compact('jobs', 'filter', 'counts', 'total'));
    }

    /** Append a dated follow-up note to a remote support job. */
    public function addNote(Request $request, $id)
    {
        $data = $request->validate(['note' => 'required|string|max:2000']);
        $job = RemoteSupportJob::findOrFail($id);
        $author = auth('staff_web')->user();
        $name = $author ? trim("{$author->first_name} {$author->last_name}") : 'Staff';

        $job->notes = trim($job->notes."\n".'['.now()->format('d M Y, h:i A')." - {$name}] ".$data['note']);
        $job->save();

        return redirect()->back()->with('success', 'Note added.');
    }

    /** Job status that reflects every product diagnosed under it. */
    private function jobStatus(RemoteSupportJob $job): string
    {
        $statuses = RemoteSupportDiagnosis::where('remote_support_job_id', $job->id)->pluck('status', 'service_request_product_id');

        if ($statuses->contains('escalated')) {
            return 'escalated';
        }

        if ($statuses->contains('unresolved')) {
            return 'unresolved';
        }

        $allResolved = ServiceRequestProduct::where('service_requests_id', $job->service_request_id)
            ->pluck('id')
            ->every(fn ($productId) => ($statuses[$productId] ?? null) === 'resolved');

        return $allResolved ? 'resolved' : 'in_progress';
    }

    /** The diagnosis of one product under one job. */
    private function diagnosisFor($jobId, $productId): RemoteSupportDiagnosis
    {
        return RemoteSupportDiagnosis::where('remote_support_job_id', $jobId)
            ->where('service_request_product_id', $productId)
            ->firstOrFail();
    }

    public function view($id)
    {
        $remoteSupportJob = RemoteSupportJob::with('serviceRequest.customer', 'serviceRequest.products', 'engineer')->findOrFail($id);

        return view('/crm/assigned-jobs/view', compact('remoteSupportJob', 'id'));
    }

    public function diagnose($id, $remote_support_id)
    {
        $serviceRequestProduct = ServiceRequestProduct::with('productDiagnose', 'remoteSupportDiagnose')->findOrFail($id);
        $remoteSupportJob = RemoteSupportJob::findOrFail($remote_support_id);

        // Each product has its own diagnosis within the job
        $diagnosis = RemoteSupportDiagnosis::where('remote_support_job_id', $remote_support_id)
            ->where('service_request_product_id', $id)
            ->first();
        $remoteSupportJob->setRelation('diagnosis', $diagnosis);
        $serviceRequestProduct->setRelation('remoteSupportDiagnose', $diagnosis);
        return view('/crm/assigned-jobs/diagnose', compact('serviceRequestProduct', 'remote_support_id', 'remoteSupportJob'));
    }

    /** Puts the job and its case in the state that all the diagnosed products together give. */
    private function syncCase(RemoteSupportJob $job, ServiceRequest $case): void
    {
        $job->status = $this->jobStatus($job);
        $job->save();

        // A field engineer already took the case over: the remote job no longer decides its status.
        if (AssignedEngineer::where('service_request_id', $case->id)->where('status', 'active')->exists()) {
            return;
        }

        // The case is complete only when every product on it has been completed
        $allDone = $case->products()->get()->every(fn ($product) => $product->status === 'diagnosis_completed');
        $case->status = $job->status === 'escalated' ? 'escalated' : ($allDone ? 'completed' : 'in_progress');
        $case->save();

        if ($case->service_type === 'amc') {
            $visit = AmcScheduleMeeting::find($job->amc_schedule_meeting_id);
            if ($visit && $visit->status !== 'completed') {
                $visit->status = $allDone ? 'completed' : 'in_progress';
                $visit->save();
            }
        }
    }

    /** Work on one product of a remote job: 1 start, 2 diagnosis, 3 action taken, 4 complete, 5 send to a field engineer. */
    public function startDiagnose(Request $request, $id, $step, $remote_support_id)
    {
        $job = RemoteSupportJob::findOrFail($remote_support_id);
        $case = ServiceRequest::findOrFail($job->service_request_id);
        $product = ServiceRequestProduct::where('service_requests_id', $case->id)->findOrFail($id);
        $step = (string) $step;
        abort_unless(in_array($step, ['1', '2', '3', '4', '5'], true), 404);

        if (in_array($case->status, ['completed', 'cancelled', 'closed'], true)) {
            return redirect()->back()->with('error', 'This case is already '.$case->status.'.');
        }
        $current = RemoteSupportDiagnosis::where('remote_support_job_id', $job->id)->where('service_request_product_id', $product->id)->value('status');
        if ($current === 'resolved' || $current === 'escalated') {
            return redirect()->back()->with('error', $current === 'resolved' ? 'This product is already resolved.' : 'This product was already sent for an on-site visit.');
        }
        // An unresolved product can still be sent to a field engineer.
        if ($current === 'unresolved' && $step !== '5') {
            return redirect()->back()->with('error', 'This product was closed as unresolved. Escalate it to an on-site visit.');
        }

        if ($step === '1') {
            $data = $request->validate([
                'client_connected' => 'required|string|max:255',
                'client_confirmation' => 'required|string|max:5000',
                'remote_tool' => 'required|string|max:255',
            ]);

            DB::transaction(function () use ($data, $job, $case, $product) {
                RemoteSupportDiagnosis::updateOrCreate([
                    'remote_support_job_id' => $job->id,
                    'service_request_product_id' => $product->id,
                ], [
                    'client_connected_via' => $data['client_connected'],
                    'client_confirmation' => $data['client_confirmation'],
                    'remote_tool' => $data['remote_tool'],
                    'status' => 'in_progress',
                ]);
                $product->status = 'in_progress';
                $product->save();
                $this->syncCase($job, $case);
            });

            return redirect()->back()->with('success', 'Job started: remote session details saved.');
        }

        if ($step === '2') {
            $request->validate([
                'diagnosis_list' => 'required|array|min:1',
                'diagnosis_list.*' => 'string|max:255',
                'diagnosis_notes' => 'required|string|max:5000',
            ], ['diagnosis_list.required' => 'Tick at least one diagnosis type.']);

            $diagnosis = $this->diagnosisFor($job->id, $product->id);
            $diagnosis->diagnosis_list = json_encode($request->input('diagnosis_list', []));
            $diagnosis->diagnosis_notes = $request->diagnosis_notes;
            $diagnosis->save();

            return redirect()->back()->with('success', 'Diagnosis saved.');
        }

        if ($step === '3') {
            // Screenshots and logs are optional; the fix description is what marks this step done.
            $request->validate(['fix_description' => 'required|string|max:5000']);

            $diagnosis = $this->diagnosisFor($job->id, $product->id);
            $diagnosis->fix_description = $request->fix_description;
            $diagnosis->before_screenshots = FileUpload::fileUpload($request->before_screenshot, 'assignment-workflows/screenshots');
            $diagnosis->after_screenshots = FileUpload::fileUpload($request->after_screenshot, 'assignment-workflows/screenshots');
            $diagnosis->logs = FileUpload::fileUpload($request->logs, 'assignment-workflows/logs');
            $diagnosis->save();

            return redirect()->back()->with('success', 'Action taken saved.');
        }

        if ($step === '4') {
            $data = $request->validate([
                'time_spent' => 'required|string|max:20',
                'result' => 'required|in:resolved,unresolved',
                'client_feedback' => 'required|string|max:255',
            ]);

            DB::transaction(function () use ($data, $job, $case, $product) {
                $diagnosis = $this->diagnosisFor($job->id, $product->id);
                $diagnosis->time_spent = $data['time_spent'];
                $diagnosis->client_feedback = $data['client_feedback'];
                $diagnosis->status = $data['result'];
                $diagnosis->save();

                $job->time_spent = $data['time_spent'];
                $job->client_feedback = $data['client_feedback'];
                $product->status = $data['result'] === 'resolved' ? 'diagnosis_completed' : 'on_hold';
                $product->save();
                $this->syncCase($job, $case);
            });

            return redirect()->back()->with('success', $data['result'] === 'resolved'
                ? 'Diagnosis completed successfully.'
                : 'Saved as unresolved. If the device needs a visit, escalate it to an on-site visit.');
        }

        // Step 5. Also possible before the session started, e.g. when the customer has no internet access.
        $data = $request->validate([
            'reason_for_escalation' => 'required|string|max:255',
            'escalation_notes' => 'required|string|max:5000',
        ]);

        DB::transaction(function () use ($data, $job, $case, $product) {
            RemoteSupportDiagnosis::updateOrCreate([
                'remote_support_job_id' => $job->id,
                'service_request_product_id' => $product->id,
            ], $data + ['status' => 'escalated']);
            $job->escalate_at = now();
            $product->status = 'pending';
            $product->save();
            $this->syncCase($job, $case);
        });

        $page = $case->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request';
        StaffAlert::send('On-site visit needed', "Remote support could not solve case {$case->request_id} ({$product->name}): {$data['reason_for_escalation']}. Please assign a field engineer.", 'service', $page, [$case->id]);
        $request->attributes->set('crm_notified', true);

        return redirect()->back()->with('success', 'Case escalated to an on-site visit. Assign a field engineer on the service request page.');
    }

    public function edit($id)
    {
        return redirect()->route('assigned-jobs.view', $id);
    }

    public function update(Request $request, $id)
    {
        $assignment = JobAssignment::findOrFail($id);

        $request->validate([
            'status' => 'required|in:Pending,In Progress,Completed,Cancelled',
            'notes' => 'nullable|string',
        ]);

        $assignment->status = $request->status;
        $assignment->notes = $request->notes;

        if ($request->status == 'In Progress' && ! $assignment->started_at) {
            $assignment->started_at = now();
        }

        if ($request->status == 'Completed' && ! $assignment->completed_at) {
            $assignment->completed_at = now();
        }

        $assignment->save();

        return redirect()->route('assigned-jobs.index')->with('success', 'Assigned job updated successfully.');
    }

    public function delete($id)
    {
        $assignment = JobAssignment::findOrFail($id);
        $assignment->delete();

        return redirect()->route('assigned-jobs.index')->with('success', 'Assigned job deleted successfully.');
    }

    /**
     * Start Job - Save client connection details
     */
    public function startJob(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'client_connected' => 'required|string',
            'client_confirmation' => 'required|string',
            'remote_tool' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 400);
        }

        $assignment = JobAssignment::findOrFail($id);

        // Create or update workflow
        $workflow = AssignmentWorkflow::updateOrCreate(
            ['job_assignment_id' => $id],
            [
                'client_connected_via' => $request->client_connected,
                'client_confirmation' => $request->client_confirmation,
                'remote_tool_used' => $request->remote_tool,
                'start_job_completed_at' => now(),
            ]
        );

        // Update assignment status to In Progress
        $assignment->update(['status' => 'In Progress', 'started_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Job started successfully',
            'data' => $workflow,
        ]);
    }

    /**
     * Perform Diagnosis - Save diagnosis details
     */
    public function performDiagnosis(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'diagnosis_types' => 'required|array|min:1',
            'diagnosis_notes' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 400);
        }

        $workflow = AssignmentWorkflow::where('job_assignment_id', $id)->firstOrFail();

        $workflow->update([
            'diagnosis_types' => $request->diagnosis_types,
            'diagnosis_notes' => $request->diagnosis_notes,
            'diagnosis_completed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Diagnosis saved successfully',
            'data' => $workflow,
        ]);
    }

    /**
     * Take Action - Save action taken details with file uploads
     */
    public function takeAction(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'fix_description' => 'required|string',
            'before_screenshot' => 'nullable|file|mimes:jpeg,png,jpg,gif|max:2048',
            'after_screenshot' => 'nullable|file|mimes:jpeg,png,jpg,gif|max:2048',
            'logs' => 'nullable|file|mimes:txt,pdf,log|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 400);
        }

        $workflow = AssignmentWorkflow::where('job_assignment_id', $id)->firstOrFail();

        $data = [
            'fix_description' => $request->fix_description,
            'action_taken_completed_at' => now(),
        ];

        // Handle file uploads
        if ($request->hasFile('before_screenshot')) {
            $data['before_screenshot'] = $request->file('before_screenshot')->store('assignment-workflows/screenshots', 'public');
        }

        if ($request->hasFile('after_screenshot')) {
            $data['after_screenshot'] = $request->file('after_screenshot')->store('assignment-workflows/screenshots', 'public');
        }

        if ($request->hasFile('logs')) {
            $data['logs_file'] = $request->file('logs')->store('assignment-workflows/logs', 'public');
        }

        $workflow->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Action taken saved successfully',
            'data' => $workflow,
        ]);
    }

    /**
     * Complete Job - Save completion details and mark as completed
     */
    public function completeJob(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'time_spent' => 'required|date_format:H:i',
            'result' => 'required|in:Resolved - Remote,Unresolved - Remote',
            'client_feedback' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 400);
        }

        $assignment = JobAssignment::findOrFail($id);
        $workflow = AssignmentWorkflow::where('job_assignment_id', $id)->firstOrFail();

        // Update workflow
        $workflow->update([
            'time_spent' => $request->time_spent,
            'result' => $request->result,
            'client_feedback' => $request->client_feedback,
            'job_completed_at' => now(),
        ]);

        // Update assignment status to Completed
        $assignment->update([
            'status' => 'Completed',
            'completed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Job completed successfully',
            'data' => $workflow,
        ]);
    }

    /**
     * Escalate to On-Site - Create a field issue
     */
    public function escalateToOnSite(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason_for_escalation' => 'required|string',
            'escalation_notes' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 400);
        }

        $assignment = JobAssignment::with(['job', 'engineer'])->findOrFail($id);

        // Create field issue
        $fieldIssue = FieldIssue::create([
            'job_assignment_id' => $id,
            'job_id' => $assignment->job_id,
            'engineer_id' => $assignment->engineer_id,
            'customer_name' => $assignment->job->first_name . ' ' . $assignment->job->last_name,
            'customer_phone' => $assignment->job->phone,
            'customer_email' => $assignment->job->email,
            'location' => $assignment->job->address . ', ' . $assignment->job->city,
            'issue_type' => $assignment->job->issue_type,
            'issue_description' => $assignment->job->description,
            'priority' => $assignment->job->priority_level,
            'reason_for_escalation' => $request->reason_for_escalation,
            'escalation_notes' => $request->escalation_notes,
            'status' => 'Pending',
        ]);

        // Keep assignment status as Pending (do not cancel it)
        // The field issue itself is created with status 'Pending', so we leave the assignment status unchanged
        $assignment->update(['status' => 'Pending']);

        return response()->json([
            'success' => true,
            'message' => 'Job escalated to on-site successfully',
            'data' => $fieldIssue,
        ]);
    }
}
