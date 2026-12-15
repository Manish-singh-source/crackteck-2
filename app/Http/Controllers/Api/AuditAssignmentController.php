<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendFcmNotification;
use App\Models\AuditAssignment;
use App\Models\Lead;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AuditAssignmentController extends Controller
{
    /**
     * List audit assignments.
     * Sales Manager sees all (with optional lead_id/status filters); Field Executive sees only their own.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer',
            'lead_id' => 'nullable|integer|exists:leads,id',
            'status'  => 'nullable|in:pending,in_progress,completed',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $userId = $request->user_id;
        $staff  = Staff::find($userId);

        if (! $staff) {
            return response()->json(['success' => false, 'message' => 'Staff not found'], 404);
        }

        $query = AuditAssignment::with(['lead.customer', 'lead.customerAddress', 'fieldExecutive', 'assignedBy', 'devices']);

        // Field Executive sees only their assigned audits
        if ($this->isFieldExecutive($staff)) {
            $query->where('field_executive_id', $userId);
        }

        if ($request->filled('lead_id')) {
            $query->where('lead_id', $request->integer('lead_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $assignments = $query->orderByDesc('created_at')->get();

        return response()->json(['success' => true, 'data' => $assignments]);
    }

    /**
     * Sales Manager creates an audit assignment for a lead.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id'              => 'required|integer',
            'lead_id'              => 'required|integer|exists:leads,id',
            'field_executive_id'   => 'required|integer|exists:staff,id',
            'scheduled_date'       => 'required|date',
            'location'             => 'nullable|string|max:500',
            'client_contact'       => 'nullable|string|max:20',
            'notes'                => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $lead = Lead::with(['customer', 'customerAddress'])->find($request->lead_id);
        $defaultLocation = $lead?->customerAddress
            ? trim(implode(', ', array_filter([
                $lead->customerAddress->address1,
                $lead->customerAddress->city,
                $lead->customerAddress->state,
                $lead->customerAddress->pincode,
            ])))
            : null;

        $assignment = AuditAssignment::create([
            'lead_id'            => $request->lead_id,
            'field_executive_id' => $request->field_executive_id,
            'assigned_by'        => $request->user_id,
            'scheduled_date'     => $request->scheduled_date,
            'location'           => $request->location ?: $defaultLocation,
            'client_contact'     => $request->client_contact ?: $lead?->customer?->phone,
            'notes'              => $request->notes,
            'status'             => 'pending',
        ]);

        $assignment->load(['lead.customer', 'lead.customerAddress', 'fieldExecutive', 'assignedBy']);

        if ($assignment->fieldExecutive) {
            try {
                $url = route('audit.view', $assignment->id);
                $title = 'New Site Audit Assigned';
                $body = "Audit #{$assignment->id} scheduled on {$assignment->scheduled_date?->format('d M Y')}.";
                $assignment->fieldExecutive->notify(new CrmActivityNotification([
                    'title'      => $title,
                    'message'    => $body,
                    'category'   => 'audit',
                    'route_name' => 'audit_assigned',
                    'url'        => $url,
                    'created_at' => now()->toIso8601String(),
                ]));
                SendFcmNotification::dispatch(
                    [$assignment->fieldExecutive->id],
                    $title,
                    $body,
                    [
                        'category' => 'audit',
                        'type'     => 'audit_assigned',
                        'audit_id' => (string) $assignment->id,
                        'lead_id'  => (string) $assignment->lead_id,
                        'url'      => $url,
                    ]
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['success' => true, 'message' => 'Audit assigned successfully.', 'data' => $assignment], 201);
    }

    /**
     * Get a single audit assignment with all devices.
     */
    public function show(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $assignment = AuditAssignment::with(['lead.customer', 'fieldExecutive', 'assignedBy', 'devices'])->find($id);

        if (! $assignment) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        return response()->json(['success' => true, 'data' => $assignment]);
    }

    /**
     * Update status of an audit assignment (Field Exec: pending→in_progress, in_progress→completed).
     */
    public function updateStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer',
            'status'  => 'required|in:pending,in_progress,completed',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $assignment = AuditAssignment::find($id);

        if (! $assignment) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        $assignment->update(['status' => $request->status]);

        return response()->json(['success' => true, 'message' => 'Audit status updated.', 'data' => $assignment]);
    }

    /**
     * Field Executive submits the completed audit report.
     */
    public function submit(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $assignment = AuditAssignment::with('devices')->find($id);

        if (! $assignment) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        if ($assignment->field_executive_id != $request->user_id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        if ($assignment->devices->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Cannot submit — no devices have been added to this audit'], 422);
        }

        $assignment->update([
            'status'       => 'completed',
            'submitted_at' => now(),
        ]);

        $assignment->loadMissing(['lead.staff', 'assignedBy', 'fieldExecutive']);
        $recipientIds = collect([$assignment->assigned_by, $assignment->lead?->staff_id])
            ->filter()
            ->unique()
            ->values();

        if ($recipientIds->isNotEmpty()) {
            try {
                $url = route('audit.view', $assignment->id);
                $execName = trim(($assignment->fieldExecutive?->first_name ?? '') . ' ' . ($assignment->fieldExecutive?->last_name ?? '')) ?: 'Field Executive';
                $title = 'Site Audit Completed';
                $body = "{$execName} submitted audit #{$assignment->id} with {$assignment->devices->count()} device(s).";

                $recipients = Staff::whereIn('id', $recipientIds)->get();
                $recipients->each(fn (Staff $staff) => $staff->notify(new CrmActivityNotification([
                    'title'      => $title,
                    'message'    => $body,
                    'category'   => 'audit',
                    'route_name' => 'audit_submitted',
                    'url'        => $url,
                    'created_at' => now()->toIso8601String(),
                ])));

                SendFcmNotification::dispatch(
                    $recipients->pluck('id')->all(),
                    $title,
                    $body,
                    [
                        'category' => 'audit',
                        'type'     => 'audit_submitted',
                        'audit_id' => (string) $assignment->id,
                        'lead_id'  => (string) $assignment->lead_id,
                        'url'      => $url,
                    ]
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['success' => true, 'message' => 'Audit submitted successfully.', 'data' => $assignment]);
    }

    /**
     * Download Audit Report PDF (matches Web CRM audit.pdf).
     */
    public function downloadPdf($id)
    {
        $audit = AuditAssignment::with([
            'lead.customer',
            'lead.customerAddress',
            'fieldExecutive',
            'assignedBy',
            'devices',
        ])->find($id);

        if (! $audit) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        $pdf = Pdf::loadView('crm.audit.report_pdf', compact('audit'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('Audit-Report-' . $audit->id . '.pdf');
    }

    private function isFieldExecutive(Staff $staff): bool
    {
        $role = strtolower(str_replace([' ', '-'], '_', $staff->staff_role ?? ''));
        return in_array($role, ['field_executive', 'fieldexecutive', 'field_exec']);
    }
}
