<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\Lead;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class LeadController extends Controller
{
    /**
     * Production contains both the legacy `Salesperson` value and the newer
     * canonical `sales_person` value.  Treat them as the same role so a valid
     * sales staff JWT is not rejected just because of a saved label.
     */
    private function isSalesPerson(Staff $staff): bool
    {
        $role = strtolower(trim((string) $staff->staff_role));
        $role = str_replace([' ', '-'], '_', $role);

        return in_array($role, ['sales_person', 'salesperson'], true);
    }

    private function isManagerOrAdmin(Staff $staff): bool
    {
        $role = strtolower(trim((string) $staff->staff_role));
        $role = str_replace([' ', '-'], '_', $role);

        return in_array($role, ['admin', 'super_admin', 'manager', 'crm_manager', 'operation_manager', 'operations_manager'], true);
    }

    private function leadRelations(): array
    {
        return ['customer', 'companyDetails', 'customerAddress', 'staff', 'latestAuditAssignment', 'quotation', 'amcs'];
    }

    private function salesPersonForbiddenResponse(Request $request): ?JsonResponse
    {
        $staff = Staff::find($request->integer('user_id'));

        if ($staff && ($this->isSalesPerson($staff) || $this->isManagerOrAdmin($staff))) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'User is not authorized for lead management.',
        ], 403);
    }

    private function findAccessibleLead(Staff $staff, $leadId): ?Lead
    {
        $query = Lead::with($this->leadRelations())->where('id', $leadId);

        if (! $this->isManagerOrAdmin($staff)) {
            $query->where(function ($q) use ($staff) {
                $q->where('staff_id', $staff->id)
                    ->orWhereNull('staff_id');
            });
        }

        return $query->first();
    }

    /**
     * List active staff members filtered by role (e.g., field_executive, sales_person).
     */
    public function staffMembers(Request $request): JsonResponse
    {
        $roleParam = strtolower(str_replace([' ', '-'], '_', trim((string) $request->query('role', ''))));

        $query = Staff::query()
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted']);
            });

        if ($roleParam === 'field_executive' || $roleParam === 'engineer') {
            $query->whereIn('staff_role', ['engineer', 'field_executive', 'Field Executive', 'Field_executive', 'field_exec']);
        } elseif ($roleParam === 'sales_person' || $roleParam === 'salesperson') {
            $query->whereIn('staff_role', ['sales_person', 'Salesperson', 'Sales Person']);
        } elseif ($roleParam !== '') {
            $query->whereRaw("LOWER(REPLACE(REPLACE(staff_role, ' ', '_'), '-', '_')) = ?", [$roleParam]);
        }

        $members = $query->orderBy('first_name')->orderBy('last_name')->get()->map(fn (Staff $member) => [
            'id'         => $member->id,
            'staff_code' => $member->staff_code,
            'first_name' => $member->first_name,
            'last_name'  => $member->last_name,
            'full_name'  => trim(($member->first_name ?? '') . ' ' . ($member->last_name ?? '')),
            'staff_role' => $member->staff_role,
            'phone'      => $member->phone,
            'email'      => $member->email,
        ])->values();

        return response()->json([
            'success' => true,
            'data'    => $members,
        ]);
    }

    /**
     * Get all leads for a user (with optional status & unassigned filters).
     */
    public function index(Request $request)
    {
        // Create validator
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer|exists:staff,id',
            'status'  => 'nullable|in:new,contacted,qualified,proposal,won,lost,nurture',
        ]);

        // Check for validation errors
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($forbidden = $this->salesPersonForbiddenResponse($request)) {
            return $forbidden;
        }

        $validatedData = $validator->validated();
        $staff = Staff::find($validatedData['user_id']);

        $query = Lead::with($this->leadRelations())->orderByDesc('created_at');

        if ($staff && ! $this->isManagerOrAdmin($staff)) {
            $includeUnassigned = $request->boolean('include_unassigned', false);
            $query->where(function ($q) use ($validatedData, $includeUnassigned) {
                $q->where('staff_id', $validatedData['user_id']);
                if ($includeUnassigned) {
                    $q->orWhereNull('staff_id');
                }
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $leads = $query->paginate();

        return LeadResource::collection($leads);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // Customer fields
            'user_id' => 'required|integer|exists:staff,id',
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'phone' => 'required|string|max:10',
            'email' => 'required|email',

            // Address fields
            'address1' => 'required|string',
            'address2' => 'nullable|string',
            'city' => 'required|string',
            'state' => 'required|string',
            'country' => 'nullable|string',
            'pincode' => 'required|string',

            // Lead fields
            'requirement_type' => 'required|string',
            'budget_range' => 'required|string',
            'urgency' => 'required|in:low,medium,high,critical',
            'notes' => 'nullable|string',
            // 'status' => 'nullable|in:new,contacted,qualified,proposal,won,lost,nurture',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        if ($forbidden = $this->salesPersonForbiddenResponse($request)) {
            return $forbidden;
        }

        try {
            DB::beginTransaction();

            // Generate customer code in incremental format
            $lastCustomer = Customer::orderBy('id', 'desc')->first();
            $lastCustomerCode = $lastCustomer?->customer_code ?? 'CUST0000';
            $customerCode = str_replace('CUST', '', $lastCustomerCode);
            $customerCode = (int) $customerCode + 1;
            $customerCode = 'CUST'.str_pad($customerCode, 4, '0', STR_PAD_LEFT);

            // 1. Create or find customer
            $customer = Customer::firstOrCreate(
                ['phone' => $request->phone],
                [
                    'customer_code' => $customerCode,
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'email' => $request->email,
                    'customer_type' => 'both',
                    'source_type' => 'lead',
                    'is_lead' => true,
                    'created_by' => $request->user_id,
                ]
            );

            // 2. Create customer address
            $customerAddress = CustomerAddressDetail::create([
                'customer_id' => $customer->id,
                'branch_name' => 'Lead Address',
                'address1' => $request->address1,
                'address2' => $request->address2,
                'city' => $request->city,
                'state' => $request->state,
                'country' => $request->country ?? 'India',
                'pincode' => $request->pincode,
                'is_primary' => 'yes',
            ]);

            // Handle file upload
            $filePath = null;
            if ($request->hasFile('file')) {
                $file = $request->file('file');
                $filename = time().'.'.$file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/lead/file'), $filename);
                $filePath = 'uploads/crm/lead/file/'.$filename;
            }

            // 3. Create lead with customer_id and customer_address_id
            $leadNumber = 'LD-'.date('YmdHis').'-'.$request->user_id;

            $lead = Lead::create([
                'customer_id' => $customer->id,
                'staff_id' => $request->input('staff_id', $request->user_id),
                'customer_address_id' => $customerAddress->id,
                'lead_number' => $leadNumber,
                'requirement_type' => $request->requirement_type,
                'budget_range' => $request->budget_range,
                'estimated_value' => $request->estimated_value,
                'urgency' => $request->urgency,
                'status' => $request->status ?? 'new',
                'notes' => $request->notes,
            ]);

            DB::commit();

            if (! $lead) {
                return response()->json(['message' => 'Lead not created'], 500);
            }

            $lead->load($this->leadRelations());

            return new LeadResource($lead);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => 'Failed to create lead.', 'error' => $e->getMessage()], 500);
        }
    }

    public function show(Request $request, $lead_id)
    {
        $validated = Validator::make($request->all(), ([
            'user_id' => 'required|integer|exists:staff,id',
        ]));

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        if ($forbidden = $this->salesPersonForbiddenResponse($request)) {
            return $forbidden;
        }

        $validated = $validated->validated();
        $staff = Staff::find($validated['user_id']);
        $lead = $this->findAccessibleLead($staff, $lead_id);

        if (! $lead) {
            return response()->json(['success' => false, 'message' => 'Lead not found'], 404);
        }

        return new LeadResource($lead);
    }

    public function update(Request $request, $lead_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id'          => 'required|integer|exists:staff,id',
            'staff_id'         => 'nullable|integer|exists:staff,id',
            'requirement_type' => 'nullable|string|max:255',
            'budget_range'     => 'nullable|string|max:255',
            'estimated_value'  => 'nullable|numeric|min:0',
            'urgency'          => 'nullable|in:low,medium,high,critical',
            'status'           => 'nullable|in:new,contacted,qualified,proposal,won,lost,nurture',
            'notes'            => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        if ($forbidden = $this->salesPersonForbiddenResponse($request)) {
            return $forbidden;
        }

        $validated = $validator->validated();
        $staff = Staff::find($validated['user_id']);
        $lead = $this->findAccessibleLead($staff, $lead_id);

        if (! $lead) {
            return response()->json(['success' => false, 'message' => 'Lead not found'], 404);
        }

        $updatable = collect($validated)->except('user_id')->filter(fn ($v) => $v !== null)->all();
        if (! empty($updatable)) {
            $lead->update($updatable);
        }

        $lead->load($this->leadRelations());

        return new LeadResource($lead);
    }

    /**
     * Assign a sales person to a lead (matches Web CRM assignStaff).
     */
    public function assignStaff(Request $request, $lead_id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id'  => 'required|integer|exists:staff,id',
            'staff_id' => 'required|integer|exists:staff,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        if ($forbidden = $this->salesPersonForbiddenResponse($request)) {
            return $forbidden;
        }

        $staff = Staff::find($request->integer('user_id'));
        $lead = $this->findAccessibleLead($staff, $lead_id);

        if (! $lead) {
            return response()->json(['success' => false, 'message' => 'Lead not found'], 404);
        }

        $lead->update(['staff_id' => $request->integer('staff_id')]);
        $lead->load($this->leadRelations());

        return response()->json([
            'success' => true,
            'message' => 'Sales person assigned successfully.',
            'data'    => new LeadResource($lead),
        ]);
    }

    /**
     * Update only the status of a lead (matches Web CRM updateStatus).
     */
    public function updateStatus(Request $request, $lead_id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer|exists:staff,id',
            'status'  => 'required|in:new,contacted,qualified,proposal,won,lost,nurture',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        if ($forbidden = $this->salesPersonForbiddenResponse($request)) {
            return $forbidden;
        }

        $staff = Staff::find($request->integer('user_id'));
        $lead = $this->findAccessibleLead($staff, $lead_id);

        if (! $lead) {
            return response()->json(['success' => false, 'message' => 'Lead not found'], 404);
        }

        $lead->update(['status' => $request->input('status')]);
        $lead->load($this->leadRelations());

        return response()->json([
            'success' => true,
            'message' => 'Lead status updated successfully.',
            'data'    => new LeadResource($lead),
        ]);
    }

    public function destroy(Request $request, $lead_id)
    {
        $validated = Validator::make($request->all(), ([
            'user_id' => 'required|integer|exists:staff,id',
        ]));

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        if ($forbidden = $this->salesPersonForbiddenResponse($request)) {
            return $forbidden;
        }

        $staff = Staff::find($request->integer('user_id'));
        $lead = $this->findAccessibleLead($staff, $lead_id);

        if (! $lead) {
            return response()->json(['success' => false, 'message' => 'Lead not found'], 404);
        }

        $lead->delete();

        return response()->json(['success' => true, 'message' => 'Lead deleted successfully'], 200);
    }
}
