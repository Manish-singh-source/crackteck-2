<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\DeviceSpecificDiagnosis;
use App\Models\Lead;
use App\Models\LeadBranch;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class LeadController extends Controller
{
    /**
     * Support both legacy and canonical staff role values. Existing staff
     * records were saved as `Salesperson`, while newer flows use
     * `sales_person`.
     */
    private function salesPersons()
    {
        return Staff::whereIn('staff_role', [
            'sales_person',
            'Salesperson',
            'Sales Person',
        ])->orderBy('first_name')->orderBy('last_name')->get();
    }

    public function index()
    {
        $status = request()->get('status') ?? 'all';
        $query = Lead::query();
        if ($status != 'all') {
            $query->where('status', $status);
        }
        $leads = $query->with('staff', 'customer', 'customerAddress', 'companyDetails', 'amcs')->get();

        return view('/crm/leads/index', compact('leads'));
    }

    public function create()
    {
        $salesPersons = $this->salesPersons();

        return view('/crm/leads/create', compact('salesPersons'));
    }

    public function store(Request $request)
    {
        $isNewProspect = $request->input('prospect_mode') === 'new';

        if ($isNewProspect) {
            // ── Validate new prospect fields ──
            $validator = Validator::make($request->all(), [
                'new_first_name'    => 'required|string|max:255',
                'new_last_name'     => 'nullable|string|max:255',
                'new_phone'         => 'required|string|max:30|unique:customers,phone',
                'new_email'         => 'nullable|email|max:255|unique:customers,email',
                'shipping_address1' => 'required|string|max:255',
                'shipping_city'     => 'required|string|max:100',
                'shipping_state'    => 'required|string|max:100',
                'shipping_pincode'  => 'required|string|max:20',
                'shipping_phone'    => 'required|string|max:30',
                'sales_person_id'   => 'required|exists:staff,id',
                'lead_category'    => 'required|in:product,service',
                'requirement_type'  => 'required',
                'product_name'     => 'required_if:lead_category,product|nullable|string|max:255',
                'product_quantity' => 'nullable|integer|min:1',
                'service_type'     => 'required_if:lead_category,service|nullable|string|max:50',
                'service_name'     => 'required_if:lead_category,service|nullable|string|max:255',
                'urgency'           => 'required|in:low,medium,high,critical',
                'status'            => 'required|in:new,contacted,qualified,proposal,won,lost,nurture',
                'estimated_value'   => 'nullable|numeric',
            ], [
                'new_phone.unique' => 'A customer with this phone number already exists. Choose "Existing customer" instead.',
                'new_email.unique' => 'A customer with this email already exists. Choose "Existing customer" instead.',
            ]);

            if ($validator->fails()) {
                return back()->withErrors($validator)->withInput();
            }

            // Create customer record for the new prospect
            $customer = Customer::create([
                'first_name'    => $request->new_first_name,
                'last_name'     => $request->new_last_name ?? '',
                'phone'         => $request->new_phone,
                'email'         => $request->new_email ?? null,
                'customer_code' => 'CUST-' . strtoupper(Str::random(6)),
                'status'        => 'active',
                'is_lead'       => true,
                'password'      => bcrypt(Str::random(12)),
            ]);

            // Create address for the prospect
            $address = CustomerAddressDetail::create([
                'customer_id' => $customer->id,
                'branch_name' => 'Primary',
                'address1'    => $request->shipping_address1,
                'address2'    => $request->shipping_address2 ?? null,
                'city'        => $request->shipping_city,
                'state'       => $request->shipping_state,
                'country'     => $request->shipping_country ?? 'India',
                'pincode'     => $request->shipping_pincode,
                'is_primary'  => 'yes',
            ]);

            $customerId = $customer->id;
            $addressId  = $address->id;

        } else {
            // ── Validate existing customer fields ──
            $validator = Validator::make($request->all(), [
                'customer_id'        => 'required|exists:customers,id',
                'shipping_address_id' => 'required|exists:customer_address_details,id',
                'sales_person_id'    => 'required|exists:staff,id',
                'lead_category'     => 'required|in:product,service',
                'requirement_type'   => 'required',
                'product_name'      => 'required_if:lead_category,product|nullable|string|max:255',
                'product_quantity'  => 'nullable|integer|min:1',
                'service_type'      => 'required_if:lead_category,service|nullable|string|max:50',
                'service_name'      => 'required_if:lead_category,service|nullable|string|max:255',
                'urgency'            => 'required|in:low,medium,high,critical',
                'status'             => 'required|in:new,contacted,qualified,proposal,won,lost,nurture',
                'estimated_value'    => 'nullable|numeric',
            ]);

            if ($validator->fails()) {
                return back()->withErrors($validator)->withInput();
            }

            $customerId = $request->customer_id;
            $addressId  = $request->shipping_address_id;
        }

        // Next free lead number (a count alone repeats a number after a lead is deleted)
        $n = Lead::count();
        do {
            $leadNumber = 'LEAD' . str_pad((string) ++$n, 3, '0', STR_PAD_LEFT);
        } while (Lead::where('lead_number', $leadNumber)->exists());

        $lead = new Lead;
        $lead->customer_id         = $customerId;
        $lead->staff_id            = $request->sales_person_id;
        $lead->customer_address_id = $addressId;
        $lead->lead_number         = $leadNumber;
        $lead->requirement_type    = $request->requirement_type;
        $lead->budget_range        = $request->budget_range;
        $lead->urgency             = $request->urgency;
        $lead->status              = $request->status;
        $lead->estimated_value     = $request->estimated_value;
        $lead->notes               = $this->prepareLeadNotes($request);
        $lead->save();

        return redirect()->route('leads.index')->with('success', 'Lead added successfully.');
    }

    public function view($id)
    {
        $lead = Lead::with('staff', 'customer', 'customerAddress', 'companyDetails', 'amcs.amcProducts')->findOrFail($id);
        $salesPersons = $this->salesPersons();
        $deviceTypes = DeviceSpecificDiagnosis::pluck('device_type', 'id')->toArray();
        $statusHistory = $this->statusHistory($lead);

        return view('/crm/leads/view', compact('lead', 'salesPersons', 'deviceTypes', 'statusHistory'));
    }

    /** Every status the lead has been in, oldest first, from the activity log. */
    private function statusHistory(Lead $lead): \Illuminate\Support\Collection
    {
        $staff = \App\Models\Staff::pluck(\Illuminate\Support\Facades\DB::raw("CONCAT_WS(' ', first_name, last_name)"), 'id');

        return \Illuminate\Support\Facades\DB::table('activity_log')
            ->where('subject_type', Lead::class)->where('subject_id', $lead->id)
            ->whereIn('event', ['created', 'updated'])
            ->orderBy('id')->get()
            ->map(function ($log) use ($staff) {
                $props = json_decode($log->properties, true) ?: [];
                $new = $props['attributes']['status'] ?? null;
                if ($new === null) {
                    return null;
                }

                return [
                    'from' => $log->event === 'created' ? null : ($props['old']['status'] ?? null),
                    'to' => $new,
                    'at' => \Illuminate\Support\Carbon::parse($log->created_at),
                    'by' => $log->causer_type === \App\Models\Staff::class ? ($staff[$log->causer_id] ?? null) : null,
                ];
            })->filter()->values();
    }

    public function assignStaff(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'required|exists:staff,id',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $lead = Lead::findOrFail($id);
        $lead->staff_id = $request->staff_id;
        $lead->save();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Sales person assigned successfully.']);
        }

        return redirect()->route('leads.view', $lead->id)->with('success', 'Sales person assigned successfully.');
    }

    public function updateStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:new,contacted,qualified,proposal,won,lost,nurture',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $lead = Lead::findOrFail($id);
        $lead->status = $request->status;
        $lead->save();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Lead status updated successfully.']);
        }

        if ($request->input('redirect_to') === 'index') {
            return redirect()->route('leads.index', array_filter([
                'status' => $request->input('status_filter'),
            ]))->with('success', 'Lead status updated successfully.');
        }

        return redirect()->route('leads.view', $lead->id)->with('success', 'Lead status updated successfully.');
    }

    public function edit($id)
    {
        $lead = Lead::with('customer', 'staff', 'customerAddress', 'companyDetails')->find($id);
        $salesPersons = $this->salesPersons();
        $deviceTypes = DeviceSpecificDiagnosis::pluck('device_type', 'id')->toArray();

        return view('/crm/leads/edit', compact('lead', 'salesPersons', 'deviceTypes'));
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'customer_id'         => 'required|exists:customers,id',
            'shipping_address_id' => 'required|exists:customer_address_details,id',
            'lead_category'       => 'required|in:product,service',
            'requirement_type'    => 'required',
            'product_name'       => 'required_if:lead_category,product|nullable|string|max:255',
            'product_quantity'   => 'nullable|integer|min:1',
            'service_type'       => 'required_if:lead_category,service|nullable|string|max:50',
            'service_name'       => 'required_if:lead_category,service|nullable|string|max:255',
            'budget_range'        => 'nullable',
            'urgency'             => 'required|in:low,medium,high,critical',
            'status'              => 'required|in:new,contacted,qualified,proposal,won,lost,nurture',
            'staff_id'            => 'required|exists:staff,id',
            'estimated_value'     => 'nullable|numeric',
            'notes'               => 'nullable',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $lead = Lead::findOrFail($id);
        $lead->customer_id         = $request->customer_id;
        $lead->customer_address_id = $request->shipping_address_id;
        $lead->requirement_type    = $request->requirement_type;
        $lead->budget_range        = $request->budget_range;
        $lead->urgency             = $request->urgency;
        $lead->status              = $request->status;
        $lead->staff_id            = $request->staff_id;
        $lead->estimated_value     = $request->estimated_value;
        $lead->notes               = $this->prepareLeadNotes($request, $lead);
        $lead->save();

        return redirect()->route('leads.index')->with('success', 'Lead updated successfully.');
    }

    public function delete($id)
    {
        $lead = Lead::findOrFail($id);
        $lead->delete();

        return redirect()->route('leads.index')->with('success', 'Leads deleted successfully.');
    }

    private function prepareLeadNotes(Request $request, ?Lead $lead = null): ?string
    {
        $existing = $lead && is_string($lead->notes) ? json_decode($lead->notes, true) : null;
        $details = is_array($existing) ? $existing : [];

        $details['lead_category'] = $request->input('lead_category');
        $details['requirement_type'] = $request->input('requirement_type');
        $details['additional_notes'] = $request->input('notes');

        if ($request->input('lead_category') === 'product') {
            $details['product'] = [
                'name' => $request->input('product_name'),
                'brand' => $request->input('product_brand'),
                'model' => $request->input('product_model'),
                'quantity' => $request->input('product_quantity'),
                'requirements' => $request->input('product_requirements'),
            ];
        } else {
            $details['service'] = [
                'type' => $request->input('service_type'),
                'name' => $request->input('service_name'),
                'location' => $request->input('service_location'),
                'preferred_date' => $request->input('service_preferred_date'),
                'requirements' => $request->input('service_requirements'),
            ];
            $details['products'] = collect($request->input('service_products', $details['products'] ?? []))
                ->filter(fn ($product) => collect($product)->filter(fn ($value) => filled($value))->isNotEmpty())
                ->values()
                ->all();
        }

        return json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function searchCustomers(Request $request)
    {
        $query = $request->query('q', '');

        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $customers = Customer::with('addressDetails')
            ->where(function ($q) use ($query) {
                $q->where('first_name', 'LIKE', "%{$query}%")
                    ->orWhere('last_name', 'LIKE', "%{$query}%")
                    ->orWhere('email', 'LIKE', "%{$query}%")
                    ->orWhere('phone', 'LIKE', "%{$query}%");
            })
            ->select('id', 'first_name', 'last_name', 'email', 'phone')
            ->get();

        return response()->json($customers);
    }

    public function deleteBranch($id)
    {
        $branch = LeadBranch::findOrFail($id);
        $branch->delete();

        return response()->json([
            'success' => true,
            'message' => 'Branch deleted successfully.',
        ]);
    }

    public function getBranches($leadId)
    {
        $branches = LeadBranch::where('lead_id', $leadId)->get();

        return response()->json([
            'success' => true,
            'branches' => $branches,
        ]);
    }
}
