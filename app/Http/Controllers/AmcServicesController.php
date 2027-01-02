<?php

namespace App\Http\Controllers;

use App\Models\Amc;
use App\Models\AmcScheduleMeeting;
use App\Models\AmcTicket;
use App\Models\AssignedEngineer;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * AMC periodic (quarterly) maintenance visits: the schedule board, assigning an
 * engineer to a visit, completing a visit with its maintenance report, and
 * breakdown requests raised by staff on behalf of the customer.
 *
 * Visits live in amc_schedule_meetings, one row per planned visit of an AMC contract.
 */
class AmcServicesController extends Controller
{
    private const VISIT_STATUSES = ['scheduled', 'in_progress', 'completed', 'missed'];

    /** Schedule board of every AMC visit, filterable by status, period and engineer. */
    public function index(Request $request)
    {
        $query = AmcScheduleMeeting::query()
            ->whereNotNull('amc_id')
            ->whereHas('amc')
            ->with(['amc.customer', 'amc.amcPlan', 'activeAssignment.engineer', 'remoteSupportJob.engineer']);

        $status = $request->query('status');
        if ($status === 'overdue') {
            $query->whereIn('status', ['scheduled', 'in_progress'])->whereDate('scheduled_at', '<', today());
        } elseif (in_array($status, self::VISIT_STATUSES, true)) {
            $query->where('status', $status);
        }

        if ($request->filled('from')) {
            $query->whereDate('scheduled_at', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('scheduled_at', '<=', $request->query('to'));
        }
        if ($request->filled('engineer_id')) {
            $engineerId = (int) $request->query('engineer_id');
            $query->where(function ($q) use ($engineerId) {
                $q->whereHas('activeAssignment', fn ($a) => $a->where('engineer_id', $engineerId))
                    ->orWhereHas('remoteSupportJob', fn ($r) => $r->where('staff_id', $engineerId));
            });
        }
        if ($request->filled('search')) {
            $term = '%'.$request->query('search').'%';
            $query->whereHas('amc', function ($q) use ($term) {
                $q->where('request_id', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term));
            });
        }

        $visits = $query->orderBy('scheduled_at')->paginate(25)->withQueryString();

        $all = AmcScheduleMeeting::whereNotNull('amc_id')->whereHas('amc');
        $counts = [
            'scheduled' => (clone $all)->where('status', 'scheduled')->count(),
            'in_progress' => (clone $all)->where('status', 'in_progress')->count(),
            'completed' => (clone $all)->where('status', 'completed')->count(),
            'overdue' => (clone $all)->whereIn('status', ['scheduled', 'in_progress'])->whereDate('scheduled_at', '<', today())->count(),
            'this_quarter' => (clone $all)->whereBetween('scheduled_at', [now()->startOfQuarter(), now()->endOfQuarter()])->count(),
        ];

        $engineers = $this->engineers();

        return view('crm/amc-services/index', compact('visits', 'counts', 'engineers'));
    }

    /** Old links to a single "AMC service" now open the AMC contract. */
    public function view($id)
    {
        return redirect()->route('amcs-request.view', $id);
    }

    public function edit($id)
    {
        return redirect()->route('amcs-request.edit', $id);
    }

    /**
     * Assign (or re-assign) an onsite engineer to one AMC visit.
     * The visit gets its own service request, so the engineer app's normal
     * flow (accept, start, diagnose, complete) moves the visit along.
     */
    public function assignVisitEngineer(Request $request)
    {
        $data = $request->validate([
            'amc_schedule_meeting_id' => 'required|exists:amc_schedule_meetings,id',
            'engineer_id' => 'required|exists:staff,id',
        ]);

        $visit = AmcScheduleMeeting::with('amc.amcProducts')->findOrFail($data['amc_schedule_meeting_id']);
        $amc = $visit->amc;

        if (! $amc) {
            return back()->with('error', 'This visit is not linked to an AMC contract.');
        }
        if ($visit->status === 'completed') {
            return back()->with('error', 'This visit is already completed.');
        }
        if ($amc->status !== 'active') {
            return back()->with('error', 'Engineers can only be assigned to visits of an active AMC.');
        }

        $engineer = $this->engineers()->firstWhere('id', (int) $data['engineer_id']);
        if (! $engineer) {
            return back()->with('error', 'Choose an active engineer.');
        }
        if ((int) $visit->activeAssignment?->engineer_id === (int) $engineer->id) {
            return back()->with('error', "Visit {$visit->visits_count} is already assigned to {$engineer->first_name}.");
        }

        DB::transaction(function () use ($visit, $amc, $engineer) {
            $serviceRequest = $visit->service_request_id ? ServiceRequest::find($visit->service_request_id) : null;

            if (! $serviceRequest) {
                $serviceRequest = ServiceRequest::create([
                    'request_id' => uniqid('SR-'),
                    'service_type' => 'amc',
                    'customer_id' => $amc->customer_id,
                    'customer_address_id' => $amc->customer_address_id,
                    'request_date' => now(),
                    'request_source' => 'system',
                    'visit_date' => $visit->scheduled_at,
                    'created_by' => Auth::id(),
                    'is_engineer_assigned' => 'not_assigned',
                    'status' => 'pending',
                    'amc_status' => 'active',
                    'amc_plan_id' => $amc->amc_plan_id,
                ]);

                foreach ($amc->amcProducts as $product) {
                    ServiceRequestProduct::create([
                        'service_requests_id' => $serviceRequest->id,
                        'name' => $product->name,
                        'type' => $product->type,
                        'model_no' => $product->model_no,
                        'sku' => $product->sku,
                        'hsn' => $product->hsn,
                        'purchase_date' => $product->purchase_date,
                        'brand' => $product->brand,
                        'images' => $product->images,
                        'description' => 'AMC maintenance visit '.$visit->visits_count,
                        'service_charge' => '0',
                        'status' => 'pending',
                    ]);
                }

                $visit->service_request_id = $serviceRequest->id;
                $visit->save();
            }

            $previous = AssignedEngineer::where('service_request_id', $serviceRequest->id)
                ->where('status', 'active')
                ->first();
            if ($previous) {
                $previous->update([
                    'status' => 'inactive',
                    'transferred_at' => now(),
                    'transferred_to' => $engineer->id,
                ]);
            }

            AssignedEngineer::create([
                'service_request_id' => $serviceRequest->id,
                'amc_schedule_meeting_id' => $visit->id,
                'engineer_id' => $engineer->id,
                'assignment_type' => 'individual',
                'assigned_at' => now(),
                'status' => 'active',
            ]);

            $serviceRequest->update([
                'status' => 'assigned_engineer',
                'is_engineer_assigned' => 'assigned',
                'visit_date' => $visit->scheduled_at,
            ]);
        });

        $this->tellEngineer($engineer, $visit, $amc);

        return back()->with('success', "Visit {$visit->visits_count} assigned to {$engineer->first_name} {$engineer->last_name}.");
    }

    /** Close a visit from the web panel and record its maintenance report. */
    public function completeVisit(Request $request, $id)
    {
        $data = $request->validate([
            'report' => 'required|string|max:5000',
            'remarks' => 'nullable|string|max:1000',
            'completed_at' => 'nullable|date|before_or_equal:now',
        ]);

        $visit = AmcScheduleMeeting::with(['amc', 'remoteSupportJob'])->findOrFail($id);

        if ($visit->status === 'completed') {
            return back()->with('error', 'This visit is already completed.');
        }
        if ($visit->amc && $visit->amc->status !== 'active') {
            return back()->with('error', 'Only visits of an active AMC can be completed.');
        }

        DB::transaction(function () use ($visit, $data) {
            $visit->update([
                'status' => 'completed',
                'completed_at' => $data['completed_at'] ?? now(),
                // Keep the notes the engineer logged from the app.
                'report' => trim($visit->report."\n".$data['report']),
                'remarks' => $data['remarks'] ?? $visit->remarks,
            ]);

            // Close the visit's case too, so it leaves the engineer's open-job list.
            if ($visit->service_request_id) {
                ServiceRequest::whereKey($visit->service_request_id)
                    ->where('status', '!=', 'completed')
                    ->update(['status' => 'completed']);
            }
            if ($visit->remoteSupportJob && ! in_array($visit->remoteSupportJob->status, ['resolved', 'unresolved'], true)) {
                $visit->remoteSupportJob->update(['status' => 'resolved']);
            }
        });

        return back()->with('success', "Visit {$visit->visits_count} marked completed with its maintenance report.");
    }

    /** Breakdown (unplanned) request raised by staff for a device covered by the AMC. */
    public function storeBreakdownRequest(Request $request, $amcId)
    {
        $amc = Amc::with('amcProducts')->findOrFail($amcId);

        $data = $request->validate([
            'amc_product_id' => 'nullable|integer',
            'subject' => 'required|string|max:255',
            'description' => 'required|string|max:5000',
            'priority' => 'required|in:low,medium,high',
        ]);

        if ($amc->status !== 'active' || $amc->renewalState() === 'expired') {
            return back()->with('error', 'This AMC is not running. Renew it before raising a breakdown request.');
        }

        $deviceId = $data['amc_product_id'] ?? null;
        $product = $deviceId ? $amc->amcProducts->firstWhere('id', $deviceId) : null;
        if ($deviceId && ! $product) {
            return back()->with('error', 'Select a device that is covered by this AMC.');
        }

        $ticket = AmcTicket::create([
            'ticket_no' => AmcTicket::generateTicketNo(),
            'customer_id' => $amc->customer_id,
            'amc_id' => $amc->id,
            'amc_product_id' => $product?->id,
            'service_id' => $amc->request_id,
            'product_name' => $product?->name,
            'product_brand' => $product?->brand,
            'product_model' => $product?->model_no,
            'product_type' => $product?->type,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'priority' => $data['priority'],
            'status' => 'pending',
        ]);

        return back()->with('success', "Breakdown request {$ticket->ticket_no} created.");
    }

    /** Bell and push message; it never undoes the assignment. */
    private function tellEngineer(Staff $engineer, AmcScheduleMeeting $visit, Amc $amc): void
    {
        try {
            $amc->loadMissing('customer');
            $body = "Visit {$visit->visits_count} of AMC {$amc->request_id} for ".trim("{$amc->customer?->first_name} {$amc->customer?->last_name}").' on '.\Carbon\Carbon::parse($visit->scheduled_at)->format('d M Y').'.';
            $engineer->notify(new \App\Notifications\CrmActivityNotification(['title' => 'AMC visit assigned', 'message' => $body, 'category' => 'amc_visit', 'route_name' => 'amc_visit_assigned', 'url' => null, 'created_at' => now()->toIso8601String()]));
            \App\Jobs\SendFcmNotification::dispatch([$engineer->id], 'AMC visit assigned', $body, ['type' => 'amc_visit_assigned', 'service_request_id' => (string) $visit->service_request_id], []);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function engineers()
    {
        return Staff::whereIn('staff_role', ['engineer', 'Engineer', 'remote_engineer', 'remote engineer', 'Remote Engineer'])
            ->where('status', 'active')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'staff_role']);
    }
}
