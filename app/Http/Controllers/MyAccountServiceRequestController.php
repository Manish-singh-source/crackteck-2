<?php

namespace App\Http\Controllers;

use App\Jobs\SendFcmNotification;
use App\Models\AmcTicket;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\RepairEstimate;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use App\Services\RepairEstimateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Approvals a customer can give on the website for their service requests.
 * The rules match the customer app API (AllServicesController / RepairEstimateApiController).
 */
class MyAccountServiceRequestController extends Controller
{
    /** Tabs on the page => label. Keys are service_requests.service_type values. */
    public const TYPES = [
        'quick_service' => 'Quick Service',
        'installation' => 'Installation',
        'repair' => 'Repairing',
        'amc' => 'AMC',
    ];

    public function index(Request $request)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->route('website')->with('open_login_modal', true)->with('error', 'Please login to see your services.');
        }

        return view('frontend.my-account-services', self::overview((int) Auth::guard('customer_web')->id(), self::requestedType($request)));
    }

    /** The service type tab chosen in the address, or null for all types. */
    public static function requestedType(Request $request): ?string
    {
        $type = $request->query('type');

        return is_string($type) && array_key_exists($type, self::TYPES) ? $type : null;
    }

    /** Everything the customer has in progress or waiting on them; also shown on the account dashboard and AMC page. */
    public static function overview(int $customerId, ?string $type = null): array
    {
        $showsAmc = $type === null || $type === 'amc';

        $allRequests = ServiceRequest::with([
            'activeAssignment.engineer',
            'products.diagnosisDetails',
            'products.requestParts.product',
            'products.pickups',
            'products.repairEstimates' => fn ($q) => $q->where('status', '!=', 'draft'),
            'productReturns',
        ])
            ->where('customer_id', $customerId)
            ->latest('id')
            ->get();

        // Onsite AMC enquiries stay as leads until the quotation is approved.
        $amcEnquiries = ! $showsAmc ? collect() : Lead::with('quotation')
            ->where('customer_id', $customerId)
            ->where('requirement_type', 'amc')
            ->whereNotIn('status', ['won', 'lost'])
            ->latest('id')
            ->get();

        $amcTickets = ! $showsAmc ? collect() : AmcTicket::where('customer_id', $customerId)
            ->where('status', '!=', 'resolved')
            ->latest('id')
            ->get();

        $pendingQuotations = ! $showsAmc ? collect() : Quotation::where('status', 'sent')
            ->whereHas('leadDetails', fn ($q) => $q->where('customer_id', $customerId))
            ->latest('id')
            ->get();

        return [
            'type' => $type,
            'typeCounts' => $allRequests->whereNotIn('status', ['completed', 'closed', 'cancelled'])->countBy('service_type'),
            'serviceRequests' => $type ? $allRequests->where('service_type', $type)->values() : $allRequests,
            'amcEnquiries' => $amcEnquiries,
            'amcTickets' => $amcTickets,
            'pendingQuotations' => $pendingQuotations,
        ];
    }

    public function decidePart(Request $request, $id): RedirectResponse
    {
        $approve = $this->approves($request);

        $part = ServiceRequestProductRequestPart::with('serviceRequest')->find($id);
        $this->assertOwned($part?->serviceRequest);

        if (! $part->awaitingCustomer()) {
            return back()->with('error', 'This spare part is no longer waiting for your approval.');
        }

        $status = $approve ? 'customer_approved' : 'customer_rejected';
        $part->update([
            'status' => $status,
            $status.'_at' => now(),
            'customer_decision_via' => 'customer_web',
        ]);

        $this->notifyStaff($part->serviceRequest, 'Spare part '.($approve ? 'approved' : 'rejected'));

        return back()->with('success', 'Spare part '.($approve ? 'approved.' : 'rejected.'));
    }

    public function decidePickup(Request $request, $id): RedirectResponse
    {
        $approve = $this->approves($request);

        $pickup = ServiceRequestProductPickup::with('serviceRequest')->find($id);
        $this->assertOwned($pickup?->serviceRequest);

        if ($pickup->status !== 'admin_approved') {
            return back()->with('error', 'This pickup is no longer waiting for your approval.');
        }

        $status = $approve ? 'customer_approved' : 'customer_rejected';
        $pickup->update(['status' => $status, $status.'_at' => now()]);

        $this->notifyStaff($pickup->serviceRequest, 'Device pickup '.($approve ? 'approved' : 'rejected'));

        return back()->with('success', 'Pickup '.($approve ? 'approved.' : 'rejected.'));
    }

    public function decideEstimate(Request $request, $id, RepairEstimateService $repairs): RedirectResponse
    {
        $approve = $this->approves($request);
        $request->validate(['note' => ($approve ? 'nullable' : 'required').'|string|max:900']);

        $estimate = RepairEstimate::with('serviceRequest')->where('status', '!=', 'draft')->find($id);
        $this->assertOwned($estimate?->serviceRequest);

        // responded_via only distinguishes customer from staff, so the note records the channel.
        $note = trim('[Website] '.$request->input('note'));

        try {
            $repairs->respond($estimate, $approve, 'customer_app', $note);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $approve ? 'Estimate approved. The repair will start now.' : 'Estimate rejected. Our team will contact you.');
    }

    private function approves(Request $request): bool
    {
        return $request->validate(['action' => 'required|in:approve,reject'])['action'] === 'approve';
    }

    private function assertOwned(?ServiceRequest $serviceRequest): void
    {
        $customerId = Auth::guard('customer_web')->id();

        abort_unless($customerId && $serviceRequest && (int) $serviceRequest->customer_id === (int) $customerId, 404);
    }

    private function notifyStaff(ServiceRequest $serviceRequest, string $title): void
    {
        try {
            $payload = [
                'title' => $title.' (Website)',
                'message' => "{$title} by the customer on request #{$serviceRequest->request_id}.",
                'category' => 'crm',
                'route_name' => 'service-request.view-quick-service-request',
                'url' => route('service-request.view-quick-service-request', $serviceRequest->id),
                'created_at' => now()->toIso8601String(),
            ];

            $staff = Staff::query()
                ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted']))
                ->get();
            $staff->each(fn ($member) => $member->notify(new CrmActivityNotification($payload)));
            SendFcmNotification::dispatch($staff->pluck('id')->all(), $payload['title'], $payload['message'], ['category' => 'crm', 'url' => $payload['url']], []);
        } catch (\Throwable $e) {
            report($e); // never fail the customer's decision because of a notification
        }
    }
}
