<?php

namespace App\Http\Controllers;

use App\Models\AssignedEngineer;
use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\EngineerDiagnosisDetail;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductPickup;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Round 5, in-house repair paperwork:
 *  row 78 walk-in (direct in-house) repair case, row 75 pickup / intake photos,
 *  row 76 pickup slip, row 61 diagnosis videos, row 56 OTR (onsite technical report).
 */
class ServiceCaseDocsController extends Controller
{
    /* ------------------------------------------------------------- Row 78: walk-in case */

    public function walkInCreate()
    {
        $customers = Customer::orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone', 'email']);
        $engineers = Staff::where('staff_role', 'engineer')->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);
        $services = DB::table('covered_items')->whereNull('deleted_at')->whereIn('service_type', ['quick_service', 'repair'])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active'))->orderBy('service_name')->get(['id', 'service_type', 'service_name', 'service_charge']);

        return view('crm.service-request.walk-in', compact('customers', 'engineers', 'services'));
    }

    public function walkInStore(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'nullable|required_without:phone|exists:customers,id',
            'first_name' => 'required_without:customer_id|nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'phone' => 'required_without:customer_id|nullable|digits:10|unique:customers,phone',
            'email' => 'required_without:customer_id|nullable|email|max:150|unique:customers,email', // customers.email cannot be empty
            'address1' => 'nullable|string|max:255',
            // The address table needs city, state and pincode, so ask for them whenever an address is given.
            'city' => 'nullable|required_with:address1|string|max:100',
            'state' => 'nullable|required_with:address1|string|max:100',
            'pincode' => 'nullable|required_with:address1|digits:6',
            'engineer_id' => ['required', \Illuminate\Validation\Rule::exists('staff', 'id')->where('staff_role', 'engineer')->where('status', 'active')],
            'covered_item_id' => 'required|exists:covered_items,id',
            'device_name' => 'required|string|max:255',
            'device_type' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:100',
            'model_no' => 'nullable|string|max:100',
            'serial_no' => 'nullable|string|max:100',
            'issue' => 'required|string|max:255',
            'condition_notes' => 'nullable|string|max:2000',
            'accessories' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:6',
            'photos.*' => 'image|max:8192',
        ], [], ['address1' => 'address']);

        $service = DB::table('covered_items')->find($data['covered_item_id']);

        [$case, $pickup] = DB::transaction(function () use ($data, $request, $service) {
            if (! empty($data['customer_id'])) {
                $customer = Customer::findOrFail($data['customer_id']);
                $addressId = CustomerAddressDetail::where('customer_id', $customer->id)->orderByDesc('is_primary')->value('id');
            } else {
                $customer = Customer::create([
                    'customer_code' => 'CUST'.str_pad((Customer::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] ?? null,
                    'phone' => $data['phone'],
                    'email' => $data['email'] ?? null,
                    'customer_type' => 'non_amc',
                    'source_type' => 'admin_panel',
                ]);
                $addressId = ! empty($data['address1']) ? CustomerAddressDetail::create([
                    'customer_id' => $customer->id, 'branch_name' => 'Home', 'address1' => $data['address1'],
                    'city' => $data['city'], 'state' => $data['state'], 'pincode' => $data['pincode'], 'country' => 'India',
                    'is_primary' => 'yes',
                ])->id : null;
            }

            $case = ServiceRequest::create([
                'request_id' => app(ServiceRequestController::class)->generateServiceId(),
                'service_type' => 'quick_service', // the in-house workshop flow lives on the quick-service case page
                'customer_id' => $customer->id,
                'customer_address_id' => $addressId,
                'request_date' => now(),
                'request_source' => 'system',
                'created_by' => auth('staff_web')->id(),
                'is_engineer_assigned' => 'assigned',
                'status' => 'picked',
            ]);

            $assignment = AssignedEngineer::create([
                'service_request_id' => $case->id,
                'engineer_id' => $data['engineer_id'],
                'assignment_type' => 'individual',
                'assigned_at' => now(),
                'status' => 'active',
                'is_approved_by_engineer' => 1,
                'engineer_approved_at' => now(),
                'notes' => 'Walk-in: device handed over at the service centre.',
            ]);

            $product = ServiceRequestProduct::create([
                'service_requests_id' => $case->id,
                'name' => $data['device_name'],
                'type' => $data['device_type'] ?? null,
                'brand' => $data['brand'] ?? null,
                'model_no' => $data['model_no'] ?? null,
                'mac_address' => $data['serial_no'] ?? null,
                'item_code_id' => $service->id,
                'service_charge' => $service->service_charge,
                'service_type' => $service->service_type,
                'description' => $data['issue'],
                'status' => 'picked',
                'workshop_engineer_id' => $data['engineer_id'],
                'workshop_assigned_at' => now(),
            ]);

            $pickup = ServiceRequestProductPickup::create([
                'request_id' => $case->id,
                'product_id' => $product->id,
                'engineer_id' => $assignment->id,
                'reason' => 'Walk-in: customer brought the device to the service centre.',
                'assigned_person_type' => 'engineer',
                'assigned_person_id' => $data['engineer_id'],
                'status' => 'received',
                'admin_approved_at' => now(),
                'customer_approved_at' => now(),
                'assigned_at' => now(),
                'picked_at' => now(),
                'received_at' => now(),
                'walk_in' => true,
                'condition_notes' => $data['condition_notes'] ?? null,
                'accessories' => $data['accessories'] ?? null,
                'pickup_photos' => $this->storePhotos($request->file('photos', []), $case->id) ?: null,
                'slip_number' => $this->nextSlipNumber(),
            ]);

            // The workshop diagnosis form updates this record (it needs one to exist).
            EngineerDiagnosisDetail::create([
                'service_request_id' => $case->id,
                'service_request_product_id' => $product->id,
                'assigned_engineer_id' => $assignment->id,
                'covered_item_id' => $service->id,
            ]);

            return [$case, $pickup];
        });

        return redirect()->route('service-request.view-quick-service-request', $case->id)
            ->with('success', "Walk-in case {$case->request_id} created. Device received with slip {$pickup->slip_number}; submit the diagnosis below.");
    }

    /* ------------------------------------------------------- Rows 75 / 76: intake + slip */

    public function pickupPhotos(Request $request, $pickupId)
    {
        $pickup = ServiceRequestProductPickup::findOrFail($pickupId);
        $data = $request->validate([
            'photos' => 'nullable|array|max:6',
            'photos.*' => 'image|max:8192',
            'condition_notes' => 'nullable|string|max:2000',
            'accessories' => 'nullable|string|max:1000',
        ]);

        if (! in_array($pickup->status, ['picked', 'received', 'completed', 'returned'], true)) {
            throw ValidationException::withMessages(['photos' => 'Intake details can be recorded once the device has been picked up.']);
        }

        $photos = array_merge($pickup->pickup_photos ?? [], $this->storePhotos($request->file('photos', []), $pickup->request_id));
        if (count($photos) > 12) {
            throw ValidationException::withMessages(['photos' => 'A pickup can have at most 12 photos.']);
        }

        $pickup->update([
            'pickup_photos' => $photos ?: null,
            'condition_notes' => $data['condition_notes'] ?? $pickup->condition_notes,
            'accessories' => $data['accessories'] ?? $pickup->accessories,
            'slip_number' => $pickup->slip_number ?: $this->nextSlipNumber(),
        ]);

        return back()->with('success', 'Pickup intake details saved.');
    }

    public function pickupSlip($pickupId)
    {
        $pickup = ServiceRequestProductPickup::with(['serviceRequest.customer', 'serviceRequest.addressDetail', 'serviceRequestProduct', 'assignedPerson'])->findOrFail($pickupId);
        if (! in_array($pickup->status, ['picked', 'received', 'completed', 'returned'], true)) {
            abort(422, 'A pickup slip is issued once the device has been picked up.');
        }
        if (! $pickup->slip_number) {
            $pickup->update(['slip_number' => $this->nextSlipNumber()]);
        }

        return view('crm.service-request.pickup-slip', compact('pickup'));
    }

    /* ------------------------------------------------------------- Row 61: diagnosis media */

    public function diagnosisMedia(Request $request, $diagnosisId)
    {
        $diagnosis = EngineerDiagnosisDetail::findOrFail($diagnosisId);
        $request->validate([
            'videos' => 'nullable|array|max:3',
            'videos.*' => 'file|mimetypes:video/mp4,video/quicktime,video/webm,video/3gpp,video/x-matroska|max:35840',
            'photos' => 'nullable|array|max:6',
            'photos.*' => 'image|max:8192',
        ]);
        if (! $request->hasFile('videos') && ! $request->hasFile('photos')) {
            throw ValidationException::withMessages(['videos' => 'Choose at least one video or photo.']);
        }

        $videos = json_decode((string) $diagnosis->diagnosis_videos, true) ?: [];
        foreach ($request->file('videos', []) as $k => $v) {
            $videos[] = $v->storeAs('diagnosis_photos/videos', 'video_'.time()."_{$k}.".$v->getClientOriginalExtension(), 'public');
        }
        $photos = json_decode((string) $diagnosis->diagnosis_photos, true) ?: [];
        foreach ($request->file('photos', []) as $k => $p) {
            $photos[] = $p->storeAs('diagnosis_photos/list', 'diag_web_'.time()."_{$k}.".$p->getClientOriginalExtension(), 'public');
        }

        $diagnosis->update([
            'diagnosis_videos' => $videos ? json_encode(array_values($videos)) : null,
            'diagnosis_photos' => $photos ? json_encode(array_values($photos)) : null,
        ]);

        return back()->with('success', 'Diagnosis media uploaded.');
    }

    /* ------------------------------------------------------------- Row 56: OTR report */

    public function otrReport($id)
    {
        $case = ServiceRequest::with([
            'customer', 'addressDetail',
            'products.diagnosisDetails.assignedEngineer.engineer',
            'activeAssignment.engineer',
        ])->findOrFail($id);

        $productIds = $case->products->pluck('id');
        $assignments = AssignedEngineer::with('engineer')->where('service_request_id', $case->id)->orderBy('assigned_at')->get();
        $parts = DB::table('service_request_product_request_parts as p')->leftJoin('products as pr', 'pr.id', '=', 'p.part_id')
            ->where('p.request_id', $case->id)->whereNull('p.deleted_at')
            ->whereNotIn('p.status', ['admin_rejected', 'customer_rejected', 'warehouse_rejected', 'cancelled'])
            ->get(['p.*', 'pr.product_name as part_name']);
        $remoteFixes = DB::table('remote_support_diagnoses')->whereIn('service_request_product_id', $productIds)->whereNotNull('fix_description')->get()->groupBy('service_request_product_id');
        $closure = DB::table('service_request_closure_requests')->where('service_request_id', $case->id)->orderByDesc('id')->first();
        $feedback = DB::table('feedback')->where('service_id', $case->id)->where('service_type', $case->service_type === 'amc' ? 'amc' : 'quick_service')->orderByDesc('id')->first();
        $quotation = DB::table('service_request_quotations')->where('request_id', $case->id)->whereNull('deleted_at')->orderByDesc('id')->first();

        return view('crm.service-request.otr-report', compact('case', 'assignments', 'parts', 'remoteFixes', 'closure', 'feedback', 'quotation'));
    }

    /* --------------------------------------------------------------------------- helpers */

    private function storePhotos(array $files, $caseId): array
    {
        $paths = [];
        foreach ($files as $k => $file) {
            $paths[] = $file->storeAs('service-request-images/pickups', "pickup_{$caseId}_".time()."_{$k}.".$file->getClientOriginalExtension(), 'public');
        }

        return $paths;
    }

    private function nextSlipNumber(): string
    {
        $prefix = 'PS-'.now()->format('Ym').'-';
        $last = ServiceRequestProductPickup::where('slip_number', 'like', $prefix.'%')->orderByDesc('slip_number')->value('slip_number');

        return $prefix.str_pad(((int) substr((string) $last, -4)) + 1, 4, '0', STR_PAD_LEFT);
    }
}
