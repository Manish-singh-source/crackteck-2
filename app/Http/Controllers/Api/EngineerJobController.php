<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssignedEngineer;
use App\Models\CashReceived;
use App\Models\Feedback;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestPayment;
use App\Models\ServiceRequestQuotation;
use App\Services\CashHandoverCode;
use App\Services\Fast2smsService;
use App\Support\ApiMediaUrl;
use App\Models\AmcScheduleMeeting;
use App\Models\EngineerDiagnosisDetail;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Services\CustomerServiceReport;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** What the engineer does on a job besides diagnosis: customer sign-off, bill, cash on delivery, handover. */
class EngineerJobController extends Controller
{
    public function signoff(Request $request, int $id)
    {
        return response()->json(['success' => true, 'data' => $this->signoffData($this->job($id))]);
    }

    public function storeSignoff(Request $request, int $id)
    {
        $case = $this->job($id);
        $data = $request->validate([
            'signed_by' => 'required|string|max:120',
            'signature' => 'required|image|mimes:png,jpg,jpeg|max:4096',
            'rating' => 'required|integer|between:1,5',
            'comments' => 'nullable|string|max:1000',
            'final_testing_done' => 'accepted',
            'demo_done' => 'accepted',
        ], [
            'final_testing_done.accepted' => 'Finish the final testing first.',
            'demo_done.accepted' => 'Show the customer that the device works first.',
        ]);

        DB::transaction(function () use ($case, $data, $request) {
            $case->forceFill([
                'closure_signature' => $request->file('signature')->store('signoff', 'public'),
                'closure_signed_by' => $data['signed_by'],
                'closure_signed_at' => now(),
                'final_testing_done' => true,
                'demo_done' => true,
            ])->save();

            Feedback::updateOrCreate(
                ['service_id' => $case->id, 'customer_id' => $case->customer_id],
                ['service_type' => $case->service_type, 'rating' => $data['rating'], 'comments' => $data['comments'] ?? null, 'source' => 'app'],
            );
        });

        return response()->json(['success' => true, 'message' => 'Customer sign-off saved.', 'data' => $this->signoffData($case)]);
    }

    public function billing(Request $request, int $id)
    {
        return response()->json(['success' => true, 'data' => $this->billData($this->job($id))]);
    }

    /** Code sent to the customer; cash can only be recorded with it. */
    public function cashOtp(Request $request, int $id)
    {
        $case = $this->job($id);
        abort_if($this->billData($case)['due'] <= 0, 422, 'Nothing is due on this job.');
        $phone = $case->customer?->phone;
        abort_unless($phone, 422, 'The customer has no phone number.');

        $otp = (string) random_int(1000, 9999);
        $sent = false;
        try {
            $sent = (bool) (app(Fast2smsService::class)->sendOtp($phone, $otp)['success'] ?? false);
        } catch (\Throwable $e) {
            Log::error('Cash OTP SMS failed', ['service_request_id' => $case->id, 'error' => $e->getMessage()]);
        }
        // Developers can read the code locally; anywhere else it only goes to the customer.
        $expose = app()->environment('local', 'testing');
        abort_if(! $sent && ! $expose, 502, 'Could not send the OTP to the customer. Please try again.');

        Cache::put("cash-otp:{$case->id}", $otp, now()->addMinutes(10));
        Cache::forget("cash-otp-tries:{$case->id}");

        return response()->json(['success' => true, 'message' => 'OTP sent to the customer.'] + ($expose ? ['otp' => $otp] : []));
    }

    public function collectCash(Request $request, int $id)
    {
        $case = $this->job($id);
        $data = $request->validate(['otp' => 'required|digits:4', 'amount' => 'required|numeric|min:0.01']);

        $otp = Cache::get("cash-otp:{$case->id}");
        abort_unless($otp, 422, 'Send the OTP to the customer first.');
        if (! hash_equals($otp, (string) $data['otp'])) {
            Cache::add("cash-otp-tries:{$case->id}", 0, now()->addMinutes(10));
            if (Cache::increment("cash-otp-tries:{$case->id}") >= 5) {
                Cache::forget("cash-otp:{$case->id}");
            }
            abort(422, 'Wrong OTP.');
        }

        DB::transaction(function () use ($case, $data, $request) {
            ServiceRequest::whereKey($case->id)->lockForUpdate()->first();
            $due = $this->billData($case)['due'];
            $amount = round((float) $data['amount'], 2);
            abort_if($amount > $due, 422, 'The amount is more than the balance due ('.number_format($due, 2).').');

            CashReceived::create([
                'customer_id' => $case->customer_id,
                'staff_id' => (int) $request->user_id,
                'service_request_id' => $case->id,
                'amount' => $amount,
                'status' => CashReceived::STATUS_CUSTOMER_PAID,
            ]);
            if ($amount >= $due) {
                ServiceRequestPayment::where('service_request_id', $case->id)->where('payment_status', '!=', 'completed')->first()
                    ?->update(['payment_method' => 'COD', 'payment_status' => 'completed']);
            }
        });
        Cache::forget("cash-otp:{$case->id}");

        return response()->json(['success' => true, 'message' => 'Cash recorded.', 'data' => $this->billData($case)]);
    }

    /** Cash the engineer has collected, with the code to hand it over. */
    public function cashInHand(Request $request)
    {
        $entries = CashReceived::with(['customer', 'serviceRequest', 'staff'])
            ->where('staff_id', auth('staff_api')->id())
            ->latest()->limit(100)->get();

        return response()->json(['success' => true, 'data' => [
            'in_hand' => round((float) CashReceived::where('staff_id', auth('staff_api')->id())->where('status', CashReceived::STATUS_CUSTOMER_PAID)->sum('amount'), 2),
            'entries' => $entries->map(fn (CashReceived $e) => [
                'id' => $e->id,
                'amount' => (float) $e->amount,
                'status' => $e->status,
                'customer' => trim($e->customer?->first_name.' '.$e->customer?->last_name),
                'reference' => $e->serviceRequest?->request_id ?? ($e->order_id ? 'Order #'.$e->order_id : ''),
                'collected_at' => $e->created_at?->format('d M Y, h:i A'),
                'handover_code' => CashHandoverCode::required($e) ? CashHandoverCode::for($e) : null,
            ])->values(),
        ]]);
    }

    /** Everything recorded about a job: report, picked-up devices, part requests, AMC log and earlier visits. */
    public function records(Request $request, int $id)
    {
        return response()->json(['success' => true, 'data' => $this->recordsData($this->job($id))]);
    }

    /** The engineer has taken a picked-up device to the workshop for in-house repair. */
    public function handover(Request $request, int $id, int $pickupId)
    {
        $case = $this->job($id);
        $data = $request->validate(['note' => 'required|string|max:500']);
        $pickup = ServiceRequestProductPickup::where('request_id', $case->id)->findOrFail($pickupId);
        abort_unless($this->canHandOver($pickup), 422, 'Only a device you picked up and have not yet handed over can be handed over.');

        $pickup->update(['handed_over_at' => now(), 'handover_note' => $data['note']]);
        \App\Services\StaffAlert::send(
            'Device handed over for in-house repair',
            "{$case->request_id}: confirm receipt of the device. ".$data['note'],
            'service_requests', 'service-request.view-quick-service-request', [$case->id]
        );

        return response()->json(['success' => true, 'message' => 'Handover recorded. The workshop will confirm receipt.', 'data' => $this->recordsData($case)]);
    }

    /** What was done to the AMC devices on this visit. */
    public function maintenanceLog(Request $request, int $id)
    {
        $case = $this->job($id);
        $data = $request->validate(['note' => 'required|string|min:5|max:1000']);
        $visit = AmcScheduleMeeting::where('service_request_id', $case->id)->latest('id')->first();
        abort_unless($visit, 422, 'This job is not an AMC visit.');

        $staff = auth('staff_api')->user();
        $line = '['.now()->format('d M Y, h:i A').' - '.trim($staff->first_name.' '.$staff->last_name).'] '.$data['note'];
        $visit->update(['report' => trim($visit->report."\n".$line)]);

        return response()->json(['success' => true, 'message' => 'Maintenance log updated.', 'data' => $this->recordsData($case)]);
    }

    /** Opened from a signed, short-lived link given by records(). */
    public function reportPdf(int $id, CustomerServiceReport $report)
    {
        return $report->download(ServiceRequest::findOrFail($id));
    }

    public function slipPdf(int $id)
    {
        $pickup = ServiceRequestProductPickup::with(['serviceRequest.customer', 'serviceRequest.addressDetail', 'serviceRequestProduct', 'assignedPerson'])->findOrFail($id);
        abort_unless(in_array($pickup->status, ServiceRequestProductPickup::COLLECTED, true), 422, 'A pickup slip is issued once the device has been picked up.');

        return Pdf::loadView('crm.service-request.pickup-slip', ['pickup' => $pickup, 'pdf' => true])
            ->setPaper('A4')->download('pickup-slip-'.$pickup->slip_number.'.pdf');
    }

    private function canHandOver(ServiceRequestProductPickup $pickup): bool
    {
        return $pickup->status === 'picked' && ! $pickup->handed_over_at
            && $pickup->assigned_person_type === 'engineer'
            && (int) $pickup->assigned_person_id === (int) auth('staff_api')->id();
    }

    private function recordsData(ServiceRequest $case): array
    {
        $signed = fn (string $route, int $id) => URL::temporarySignedRoute($route, now()->addMinutes(30), ['id' => $id]);
        $visit = AmcScheduleMeeting::where('service_request_id', $case->id)->latest('id')->first();

        $pickups = ServiceRequestProductPickup::with('serviceRequestProduct')->where('request_id', $case->id)->latest('id')->get()
            ->map(function (ServiceRequestProductPickup $p) use ($signed) {
                $collected = in_array($p->status, ServiceRequestProductPickup::COLLECTED, true);
                if ($collected && ! $p->slip_number) {
                    $p->update(['slip_number' => ServiceRequestProductPickup::nextSlipNumber()]);
                }

                return [
                    'id' => $p->id,
                    'device' => $p->serviceRequestProduct?->name,
                    'status' => $p->status,
                    'slip_number' => $p->slip_number,
                    'slip_url' => $collected ? $signed('engineer.pickup-slip', $p->id) : null,
                    'handed_over_at' => $p->handed_over_at?->format('d M Y, h:i A'),
                    'can_hand_over' => $this->canHandOver($p),
                ];
            })->values();

        $parts = ServiceRequestProductRequestPart::with('product')->where('request_id', $case->id)->latest('id')->get()
            ->map(fn ($p) => [
                'name' => $p->product?->product_name ?? 'Spare part',
                'quantity' => (int) $p->requested_quantity,
                'status' => $p->status,
                'reason' => $p->justification,
                'photos' => collect($p->request_photos ?? [])->map(fn ($path) => ApiMediaUrl::make($path))->values(),
            ])->values();

        $history = ServiceRequest::with('products')->where('customer_id', $case->customer_id)->whereKeyNot($case->id)
            ->latest('id')->limit(10)->get()
            ->map(fn (ServiceRequest $s) => [
                'reference' => $s->request_id,
                'date' => $s->created_at?->format('d M Y'),
                'status' => $s->status,
                'devices' => $s->products->pluck('name')->filter()->implode(', '),
            ])->values();

        return [
            'report_url' => EngineerDiagnosisDetail::where('service_request_id', $case->id)->exists()
                ? $signed('engineer.service-report', $case->id) : null,
            'pickups' => $pickups,
            'parts' => $parts,
            'amc_visit' => $visit ? ['status' => $visit->status, 'log' => $visit->report] : null,
            'history' => $history,
        ];
    }

    /** The job, only for the engineer it is assigned to (by login, not by a request parameter). */
    private function job(int $id): ServiceRequest
    {
        $mine = AssignedEngineer::where('service_request_id', $id)
            ->where('engineer_id', auth('staff_api')->id())
            ->where('status', 'active')
            ->exists();
        abort_unless($mine && (int) request('user_id', auth('staff_api')->id()) === (int) auth('staff_api')->id(), 403, 'You are not the engineer assigned to this service request.');

        return ServiceRequest::with('customer')->findOrFail($id);
    }

    private function signoffData(ServiceRequest $case): array
    {
        return [
            'signed' => (bool) $case->closure_signed_at,
            'signed_by' => $case->closure_signed_by,
            'signed_at' => $case->closure_signed_at,
            'signature_url' => $case->closure_signature ? ApiMediaUrl::make($case->closure_signature) : null,
            'rating' => Feedback::where('service_id', $case->id)->where('customer_id', $case->customer_id)->value('rating'),
        ];
    }

    private function billData(ServiceRequest $case): array
    {
        $bill = ServiceRequestQuotation::where('request_id', $case->id)->first();
        $total = round((float) ($bill->grand_total ?? 0), 2);
        $cash = (float) CashReceived::where('service_request_id', $case->id)->sum('amount');
        $paid = round(max($cash, (float) ($bill->paid_amount ?? 0)), 2);
        $due = round(max(0, $total - $paid), 2);

        return [
            'invoice_number' => $bill->invoice_number ?? null,
            'invoice_date' => $bill->invoice_date ?? null,
            'due_date' => $bill->due_date ?? null,
            'total' => $total,
            'paid' => $paid,
            'due' => $due,
            'status' => $total <= 0 ? 'not_billed' : ($due <= 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'pending')),
        ];
    }
}
