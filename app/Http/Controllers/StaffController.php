<?php

namespace App\Http\Controllers;

use App\Helpers\FileUpload;
use App\Http\Requests\StoreStaffRequest;
use App\Models\AssignedEngineer;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\ServiceRequestProductReturn;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;
use App\Support\PanelPermission;
use App\Support\StaffDocumentRules;
use Spatie\Permission\Models\Role;

class StaffController extends Controller
{
    //
    public function index()
    {
        $staffs = Staff::with('roles')->get();
        $roles = Role::where('name', '!=', 'Customer')->get();

        return view('/crm/access-control/staff/index', compact('staffs', 'roles'));
    }

    public function create($role = null)
    {
        $roles = Role::where('name', '!=', 'Customer')->get();
        $role = Role::find($role);

        if (! $role) {
            return view('/crm/access-control/staff/create', compact('roles'));
        }

        return view('/crm/access-control/staff/create', compact('role', 'roles'));
    }

    public function store(StoreStaffRequest $request)
    {
        $validated = $request->validated();

        try {
            $createdStaff = null;
            \DB::transaction(function () use ($request, $validated, &$createdStaff) {

                // 1. Staff (main)
                $nextNumber = (Staff::max('id') ?? 0) + 1;
                $staffCode = 'STF' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

                $staff = $createdStaff = Staff::create([
                    'staff_code' => $staffCode,
                    // same slug format the edit form and the rest of the app use (e.g. "delivery_man")
                    'staff_role' => str_replace(' ', '_', strtolower($validated['role'])),
                    'first_name' => $validated['first_name'],
                    'last_name' => $validated['last_name'] ?? null,
                    'phone' => $validated['phone'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'dob' => $validated['dob'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                    'marital_status' => $validated['marital_status'] ?? 'unmarried',
                    'employment_type' => $validated['employment_type'] ?? 'full_time',
                    'joining_date' => $validated['joining_date'] ?? null,
                    'assigned_area' => $validated['assigned_area'] ?? null,
                    'status' => $validated['status'] ?? 'active',
                ]);

                // 2. Address
                $staff->address()->create([
                    'address1' => $validated['address1'],
                    'address2' => $validated['address2'] ?? null,
                    'city' => $validated['city'],
                    'state' => $validated['state'],
                    'country' => $validated['country'],
                    'pincode' => $validated['pincode'],
                ]);
                // End

                // 3. Bank
                if (($validated['bank_acc_holder_name'] ?? null) || ($validated['bank_acc_number'] ?? null) || ($validated['bank_name'] ?? null) || ($validated['ifsc_code'] ?? null)) {
                    $passbookPath = null;
                    if ($request->hasFile('passbook_pic')) {
                        $passbookPath = FileUpload::fileUpload($request->file('passbook_pic'), 'uploads/crm/staff/passbookPic/');
                    }

                    $staff->bankDetails()->create([
                        'bank_acc_holder_name' => $validated['bank_acc_holder_name'] ?? null,
                        'bank_acc_number' => $validated['bank_acc_number'] ?? null,
                        'bank_name' => $validated['bank_name'] ?? null,
                        'ifsc_code' => $validated['ifsc_code'] ?? null,
                        'passbook_pic' => $passbookPath,
                    ]);
                }
                // End

                // 4. Work skills
                if (($validated['primary_skills'] ?? null) || ($validated['languages_known'] ?? null) || ($validated['certifications'] ?? null) || ($validated['experience'] ?? null) || ($validated['qualification'] ?? null) || $request->hasFile('qualification_certifications') || $request->hasFile('address_proof')) {
                    $certPath = null;
                    if ($request->hasFile('certifications')) {
                        $certPath = FileUpload::fileUpload($request->file('certifications'), 'uploads/crm/staff/certifications/');
                    }


                    $qualCertPath = null;
                    if ($request->hasFile('qualification_certifications')) {
                        $qualCertPath = FileUpload::fileUpload($request->file('qualification_certifications'), 'uploads/crm/staff/qualification_certifications/');
                    }

                    $addressProofPath = null;
                    if ($request->hasFile('address_proof')) {
                        $addressProofPath = FileUpload::fileUpload($request->file('address_proof'), 'uploads/crm/staff/address_proof/');
                    }

                    $staff->workSkills()->create([
                        'primary_skills' => isset($validated['primary_skills'])
                            ? json_encode($validated['primary_skills'])
                            : null,
                        'languages_known' => isset($validated['languages_known'])
                            ? json_encode($validated['languages_known'])
                            : null,
                        'certifications' => $certPath,
                        'experience' => $validated['experience'] ?? null,
                        'qualification' => $validated['qualification'] ?? null,
                        'qualification_certifications' => $qualCertPath,
                        'address_proof' => $addressProofPath,
                    ]);
                }
                // End

                // 5. Aadhar
                if (($validated['aadhar_number'] ?? null) || $request->hasFile('aadhar_front_path') || $request->hasFile('aadhar_back_path')) {
                    $aadharFront = null;
                    if ($request->hasFile('aadhar_front_path')) {
                        $aadharFront = FileUpload::fileUpload($request->file('aadhar_front_path'), 'uploads/crm/staff/aadhar/');
                    }

                    $aadharBack = null;
                    if ($request->hasFile('aadhar_back_path')) {
                        $aadharBack = FileUpload::fileUpload($request->file('aadhar_back_path'), 'uploads/crm/staff/aadhar/');
                    }

                    $staff->aadharDetails()->create([
                        'aadhar_number' => $validated['aadhar_number'] ?? null,
                        'aadhar_front_path' => $aadharFront,
                        'aadhar_back_path' => $aadharBack,
                    ]);
                }

                // 6. PAN
                if (($validated['pan_number'] ?? null) || $request->hasFile('pan_card_front_path') || $request->hasFile('pan_card_back_path')) {
                    $panFront = null;
                    if ($request->hasFile('pan_card_front_path')) {
                        $panFront = FileUpload::fileUpload($request->file('pan_card_front_path'), 'uploads/crm/staff/pan/');
                    }

                    $panBack = null;
                    if ($request->hasFile('pan_card_back_path')) {
                        $panBack = FileUpload::fileUpload($request->file('pan_card_back_path'), 'uploads/crm/staff/pan/');
                    }

                    $staff->panDetails()->create([
                        'pan_number' => $validated['pan_number'] ?? null,
                        'pan_card_front_path' => $panFront,
                        'pan_card_back_path' => $panBack,
                    ]);
                }

                // 7. Vehicle
                if (($validated['vehicle_type'] ?? null) || ($validated['vehicle_number'] ?? null) || ($validated['driving_license_no'] ?? null) || $request->hasFile('driving_license_front_path') || $request->hasFile('driving_license_back_path')) {
                    $dlFront = null;
                    if ($request->hasFile('driving_license_front_path')) {
                        $dlFront = FileUpload::fileUpload($request->file('driving_license_front_path'), 'uploads/crm/staff/drivingLicense/');
                    }

                    $dlBack = null;
                    if ($request->hasFile('driving_license_back_path')) {
                        $dlBack = FileUpload::fileUpload($request->file('driving_license_back_path'), 'uploads/crm/staff/drivingLicense/');
                    }

                    $staff->vehicleDetails()->create([
                        'vehicle_type' => $validated['vehicle_type'] ?? 'other',
                        'vehicle_number' => $validated['vehicle_number'] ?? null,
                        'driving_license_no' => $validated['driving_license_no'] ?? null,
                        'driving_license_front_path' => $dlFront,
                        'driving_license_back_path' => $dlBack,
                    ]);
                }

                // 8. Police verification
                if (($validated['police_verification'] ?? null) || ($validated['police_verification_status'] ?? null) || $request->hasFile('police_certificate')) {
                    $policeCert = null;
                    if ($request->hasFile('police_certificate')) {
                        $policeCert = FileUpload::fileUpload($request->file('police_certificate'), 'uploads/crm/staff/policeCertificate/');
                    }

                    $staff->policeVerification()->create([
                        'police_verification' => $validated['police_verification'] ?? 'no',
                        'police_verification_status' => $validated['police_verification_status'] ?? 'pending',
                        'police_certificate' => $policeCert,
                    ]);
                }
                // End
            });
        } catch (\Exception $e) {
            report($e);

            return redirect()->back()
                ->withInput()
                ->with('error', 'The staff member could not be saved. Please check the details and try again.');
        }

        if ($createdStaff && ($error = $this->syncPanelRole($createdStaff, $request))) {
            return redirect()->route('staff.index')->with('error', 'Staff created, but access role not set: '.$error);
        }

        return redirect()->route('staff.index')->with('success', 'Staff created successfully.');
    }

    public function delete($id)
    {
        $staff = Staff::find($id);
        if (! $staff) {
            return redirect()->route('staff.index')->with('error', 'Staff not found.');
        }
        $staff->delete();

        return redirect()->route('staff.index')
            ->with('success', 'Staff deleted successfully.');
    }

    public function edit($id)
    {
        $staff = Staff::with(['address', 'bankDetails', 'workSkills', 'aadharDetails', 'panDetails', 'vehicleDetails', 'policeVerification'])->findOrFail($id);
        $roles = Role::where('name', '!=', 'Customer')->get();
        // dd($staff);

        return view('/crm/access-control/staff/edit', compact('staff', 'roles'));
    }

    public function view($id)
    {
        $staff = Staff::with(['address', 'bankDetails', 'workSkills', 'aadharDetails', 'panDetails', 'vehicleDetails', 'policeVerification'])->findOrFail($id);
        $roles = Role::where('name', '!=', 'Customer')->get();

        // Total Tasks
        $totalServiceRequestTasks = ServiceRequest::withWhereHas('activeAssignment', function ($q) use ($id) {
            $q->where('engineer_id', $id);
        })
            ->whereIn('status', ['engineer_approved', 'in_progress', 'completed'])
            ->count();

        // Pickup/return modules are optional in older deployments. Do not let a
        // missing module table turn the staff detail page into a 500 response.
        $totalPickupRequestTasks = Schema::hasTable('service_request_product_pickups')
            ? ServiceRequestProductPickup::where('assigned_person_id', $id)->count()
            : 0;
        $totalReturnRequestTasks = Schema::hasTable('service_request_product_returns')
            ? ServiceRequestProductReturn::where('assigned_person_id', $id)->count()
            : 0;

        $totalTasks = $totalServiceRequestTasks + $totalPickupRequestTasks + $totalReturnRequestTasks;
        // Total Tasks End

        // Completed Tasks
        $completedServiceRequestTasks = ServiceRequest::withWhereHas('activeAssignment', function ($q) use ($id) {
            $q->where('engineer_id', $id);
        })
            ->where('status', 'completed')
            ->count();
        $completedPickupRequestTasks = Schema::hasTable('service_request_product_pickups')
            ? ServiceRequestProductPickup::where('assigned_person_id', $id)->where('status', 'completed')->count()
            : 0;
        $completedReturnRequestTasks = Schema::hasTable('service_request_product_returns')
            ? ServiceRequestProductReturn::where('assigned_person_id', $id)->where('status', 'completed')->count()
            : 0;

        $completedTasks = $completedServiceRequestTasks + $completedPickupRequestTasks + $completedReturnRequestTasks;
        // Completed Tasks End

        // Pending Tasks
        $pendingServiceRequestTasks = ServiceRequest::withWhereHas('activeAssignment', function ($q) use ($id) {
            $q->where('engineer_id', $id);
        })
            ->where('status', 'engineer_approved')
            ->count();
        $pendingPickupRequestTasks = Schema::hasTable('service_request_product_pickups')
            ? ServiceRequestProductPickup::where('assigned_person_id', $id)->where('status', 'approved')->count()
            : 0;
        $pendingReturnRequestTasks = Schema::hasTable('service_request_product_returns')
            ? ServiceRequestProductReturn::where('assigned_person_id', $id)->where('status', 'accepted')->count()
            : 0;

        $pendingTasks = $pendingServiceRequestTasks + $pendingPickupRequestTasks + $pendingReturnRequestTasks;
        // Pending Tasks End

        // In progress Tasks
        $inProgressServiceRequestTasks = ServiceRequest::withWhereHas('activeAssignment', function ($q) use ($id) {
            $q->where('engineer_id', $id);
        })
            ->where('status', 'in_progress')
            ->count();
        $inProgressPickupRequestTasks = Schema::hasTable('service_request_product_pickups')
            ? ServiceRequestProductPickup::where('assigned_person_id', $id)->where('status', 'picked')->count()
            : 0;
        $inProgressReturnRequestTasks = Schema::hasTable('service_request_product_returns')
            ? ServiceRequestProductReturn::where('assigned_person_id', $id)->where('status', 'picked')->count()
            : 0;

        $inProgressTasks = $inProgressServiceRequestTasks + $inProgressPickupRequestTasks + $inProgressReturnRequestTasks;
        // In progress Tasks End

        $stockInHand = ServiceRequestProductRequestPart::with('product', 'serviceRequest', 'serviceRequest.customer')
            ->where('engineer_id', $id)
            ->where('status', 'picked')
            ->where('request_type', 'stock_in_hand')
            ->get();

        $loginLogs = AuthenticationLog::forUser($staff)->get();

        $serviceHistory = $this->serviceHistory((int) $id);

        return view('/crm/access-control/staff/view', compact('staff', 'roles', 'totalTasks', 'completedTasks', 'pendingTasks', 'inProgressTasks', 'stockInHand', 'loginLogs', 'serviceHistory'));
    }

    /**
     * Every case this staff member worked on, newest first: onsite assignments
     * (including ones later transferred away), remote support jobs, pickups and returns.
     */
    private function serviceHistory(int $staffId)
    {
        $row = fn ($date, $kind, $case, string $role, ?string $roleStatus) => [
            'date' => $date,
            'kind' => $kind,
            'case' => $case,
            'role' => $role,
            'role_status' => $roleStatus,
        ];

        $history = collect();

        AssignedEngineer::with('serviceRequest.customer')
            ->where(fn ($q) => $q->where('engineer_id', $staffId)->orWhereHas('groupEngineers', fn ($g) => $g->where('staff.id', $staffId)))
            ->get()
            ->each(function ($a) use ($history, $row, $staffId) {
                $role = $a->assignment_type === 'group'
                    ? ('Group "'.$a->group_name.'"'.((int) $a->engineer_id === $staffId ? ' (supervisor)' : ''))
                    : 'Onsite engineer';
                $status = $a->status === 'active' ? 'Active' : ($a->transferred_to ? 'Transferred' : 'Inactive');
                $history->push($row($a->assigned_at ?? $a->created_at, 'Onsite', $a->serviceRequest, $role, $status));
            });

        if (Schema::hasTable('remote_support_jobs')) {
            \App\Models\RemoteSupportJob::with('serviceRequest.customer')->where('staff_id', $staffId)->get()
                ->each(fn ($j) => $history->push($row($j->assigned_at ?? $j->created_at, 'Remote', $j->serviceRequest, 'Remote engineer', $j->status ? ucwords(str_replace('_', ' ', $j->status)) : null)));
        }

        if (Schema::hasTable('service_request_product_pickups')) {
            ServiceRequestProductPickup::with('serviceRequest.customer')->where('assigned_person_id', $staffId)->get()
                ->each(fn ($p) => $history->push($row($p->created_at, 'Pickup', $p->serviceRequest, 'Pickup', $p->status ? ucwords(str_replace('_', ' ', $p->status)) : null)));
        }

        if (Schema::hasTable('service_request_product_returns')) {
            ServiceRequestProductReturn::with('serviceRequest.customer')->where('assigned_person_id', $staffId)->get()
                ->each(fn ($r) => $history->push($row($r->created_at, 'Return', $r->serviceRequest, 'Return delivery', $r->status ? ucwords(str_replace('_', ' ', $r->status)) : null)));
        }

        return $history->filter(fn ($h) => $h['case'])->sortByDesc('date')->values();
    }

    public function update(Request $request, $id)
    {
        $staff = Staff::findOrFail($id);

        $validated = Validator::make($request->all(), [
            // Staff main
            'staff_role' => 'required',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|unique:staff,email,' . $id . ',id',
            'password' => 'nullable|string|min:8|confirmed',
            'dob' => 'nullable|date',
            'gender' => 'nullable|in:male,female,other',
            'marital_status' => 'nullable|in:unmarried,married,divorced',
            'employment_type' => 'nullable|in:full_time,part_time,contractual',
            'joining_date' => 'nullable|date',
            'assigned_area' => 'nullable|string|max:255',
            'status' => 'nullable|in:inactive,active,resigned,terminated,blocked,suspended,pending',

            // Address
            'address1' => 'required',
            'address2' => 'nullable',
            'city' => 'required',
            'state' => 'required',
            'country' => 'required',
            'pincode' => 'required|string|max:20',

            // Bank
            'bank_acc_holder_name' => 'nullable|string|max:255',
            'bank_acc_number' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:255',
            'ifsc_code' => 'nullable|string|max:20',
            'passbook_pic' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // Work skills
            'primary_skills' => 'nullable|array',
            'primary_skills.*' => 'string',
            'languages_known' => 'nullable|array',
            'languages_known.*' => 'string',
            'certifications' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'experience' => 'nullable|integer',
            'qualification' => 'nullable|in:post-graduation,graduation,12,10',
            'qualification_certifications' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'address_proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // Aadhar
            'aadhar_number' => 'nullable|string|max:20',
            'aadhar_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'aadhar_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // PAN
            'pan_number' => 'nullable|string|max:20',
            'pan_card_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'pan_card_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // Vehicle
            'vehicle_type' => 'nullable|in:two_wheeler,three_wheeler,four_wheeler,other',
            'vehicle_number' => 'nullable|string|max:50|unique:staff_vehicle_details,vehicle_number,' . $id . ',staff_id',
            'driving_license_no' => 'nullable|string|max:50|unique:staff_vehicle_details,driving_license_no,' . $id . ',staff_id',
            'driving_license_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'driving_license_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // Police verification
            'police_verification' => 'nullable|in:no,yes',
            'police_verification_status' => 'nullable|in:pending,completed',
            'police_certificate' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);
        $validated->addRules(StaffDocumentRules::for($request, $staff));
        $validated->setCustomMessages(StaffDocumentRules::messages());

        if ($validated->fails()) {
            return back()->withErrors($validated)->withInput();
        }

        try {
            \DB::transaction(function () use ($request, $validated, $staff) {

                // 1. Staff
                $staff->update([
                    'staff_role' => $request->staff_role,
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'email' => $request->email,
                    'dob' => $request->dob ?? null,
                    'gender' => $request->gender ?? null,
                    'marital_status' => $request->marital_status ?: $staff->marital_status,
                    'employment_type' => $request->employment_type ?: $staff->employment_type,
                    'joining_date' => $request->joining_date ?? null,
                    'assigned_area' => $request->assigned_area ?? null,
                    'status' => $request->status ?: $staff->status,
                ]);

                // Leave password unchanged unless an administrator enters a new one.
                if ($request->filled('password')) {
                    $staff->update([
                        'password' => Hash::make($request->password),
                    ]);
                }

                // 2. Address
                $staff->address()->updateOrCreate([], [
                    'address1' => $request->address1,
                    'address2' => $request->address2 ?? null,
                    'city' => $request->city,
                    'state' => $request->state,
                    'country' => $request->country,
                    'pincode' => $request->pincode,
                ]);

                // ---------- File uploads to public disk (storage/app/public) ----------
                $passbookPath = null;
                if ($request->hasFile('passbook_pic')) {
                    $passbookPath = FileUpload::updateFileUpload($request->file('passbook_pic'), (string) optional($staff->bankDetails)->passbook_pic, 'uploads/crm/staff/passbookPic/');
                }

                $certPath = null;
                if ($request->hasFile('certifications')) {
                    $certPath = FileUpload::updateFileUpload($request->file('certifications'), (string) optional($staff->workSkills)->certifications, 'uploads/crm/staff/certifications/');
                }

                $aadharFront = null;
                if ($request->hasFile('aadhar_front_path')) {
                    $aadharFront = FileUpload::updateFileUpload($request->file('aadhar_front_path'), (string) optional($staff->aadharDetails)->aadhar_front_path, 'uploads/crm/staff/aadhar/');
                }

                $aadharBack = null;
                if ($request->hasFile('aadhar_back_path')) {
                    $aadharBack = FileUpload::updateFileUpload($request->file('aadhar_back_path'), (string) optional($staff->aadharDetails)->aadhar_back_path, 'uploads/crm/staff/aadhar/');
                }

                $panFront = null;
                if ($request->hasFile('pan_card_front_path')) {
                    $panFront = FileUpload::updateFileUpload($request->file('pan_card_front_path'), (string) optional($staff->panDetails)->pan_card_front_path, 'uploads/crm/staff/pan/');
                }

                $panBack = null;
                if ($request->hasFile('pan_card_back_path')) {
                    $panBack = FileUpload::updateFileUpload($request->file('pan_card_back_path'), (string) optional($staff->panDetails)->pan_card_back_path, 'uploads/crm/staff/pan/');
                }

                $dlFront = null;
                if ($request->hasFile('driving_license_front_path')) {
                    $dlFront = FileUpload::updateFileUpload($request->file('driving_license_front_path'), (string) optional($staff->vehicleDetails)->driving_license_front_path, 'uploads/crm/staff/drivingLicense/');
                }

                $dlBack = null;
                if ($request->hasFile('driving_license_back_path')) {
                    $dlBack = FileUpload::updateFileUpload($request->file('driving_license_back_path'), (string) optional($staff->vehicleDetails)->driving_license_back_path, 'uploads/crm/staff/drivingLicense/');
                }

                $policeCert = null;
                if ($request->hasFile('police_certificate')) {
                    $policeCert = FileUpload::updateFileUpload($request->file('police_certificate'), (string) optional($staff->policeVerification)->police_certificate, 'uploads/crm/staff/policeCertificate/');
                }

                $qualCertPath = null;
                if ($request->hasFile('qualification_certifications')) {
                    $qualCertPath = FileUpload::updateFileUpload($request->file('qualification_certifications'), (string) optional($staff->workSkills)->qualification_certifications, 'uploads/crm/staff/qualification_certifications/');
                }


                $addressProofPath = null;
                if ($request->hasFile('address_proof')) {
                    $addressProofPath = FileUpload::updateFileUpload($request->file('address_proof'), (string) optional($staff->workSkills)->address_proof, 'uploads/crm/staff/address_proof/');
                }

                // 3. Bank
                if ($request->filled('bank_acc_holder_name') || $request->filled('bank_acc_number') || $request->filled('bank_name') || $request->filled('ifsc_code') || $request->hasFile('passbook_pic')) {
                    $staff->bankDetails()->updateOrCreate([], [
                        'bank_acc_holder_name' => $request->bank_acc_holder_name ?? optional($staff->bankDetails)->bank_acc_holder_name,
                        'bank_acc_number' => $request->bank_acc_number ?? optional($staff->bankDetails)->bank_acc_number,
                        'bank_name' => $request->bank_name ?? optional($staff->bankDetails)->bank_name,
                        'ifsc_code' => $request->ifsc_code ?? optional($staff->bankDetails)->ifsc_code,
                        'passbook_pic' => $passbookPath ?? optional($staff->bankDetails)->passbook_pic,
                    ]);
                }

                // 4. Work skills
                if ($request->filled('primary_skills') || $request->filled('languages_known') || $request->filled('certifications') || $request->filled('experience') || $request->filled('qualification') || $request->hasFile('certifications') || $request->hasFile('qualification_certifications') || $request->hasFile('address_proof')) {
                    $staff->workSkills()->updateOrCreate([], [
                        'primary_skills' => isset($request->primary_skills)
                            ? json_encode($request->primary_skills)
                            : optional($staff->workSkills)->primary_skills,
                        'languages_known' => isset($request->languages_known)
                            ? json_encode($request->languages_known)
                            : optional($staff->workSkills)->languages_known,
                        'certifications' => $certPath ?? optional($staff->workSkills)->certifications,
                        'experience' => $request->experience ?? optional($staff->workSkills)->experience,
                        'qualification' => $request->qualification ?? optional($staff->workSkills)->qualification,
                        'qualification_certifications' => $qualCertPath ?? optional($staff->workSkills)->qualification_certifications,
                        'address_proof' => $addressProofPath ?? optional($staff->workSkills)->address_proof,
                    ]);
                }

                // 5. Aadhar
                if ($request->filled('aadhar_number') || $request->hasFile('aadhar_front_path') || $request->hasFile('aadhar_back_path')) {
                    $staff->aadharDetails()->updateOrCreate([], [
                        'aadhar_number' => $request->aadhar_number ?? optional($staff->aadharDetails)->aadhar_number,
                        'aadhar_front_path' => $aadharFront ?? optional($staff->aadharDetails)->aadhar_front_path,
                        'aadhar_back_path' => $aadharBack ?? optional($staff->aadharDetails)->aadhar_back_path,
                    ]);
                }

                // 6. PAN
                if ($request->filled('pan_number') || $request->hasFile('pan_card_front_path') || $request->hasFile('pan_card_back_path')) {
                    $staff->panDetails()->updateOrCreate([], [
                        'pan_number' => $request->pan_number ?? optional($staff->panDetails)->pan_number,
                        'pan_card_front_path' => $panFront ?? optional($staff->panDetails)->pan_card_front_path,
                        'pan_card_back_path' => $panBack ?? optional($staff->panDetails)->pan_card_back_path,
                    ]);
                }

                // 7. Vehicle
                if ($request->filled('vehicle_type') || $request->filled('vehicle_number') || $request->filled('driving_license_no') || $request->hasFile('driving_license_front_path') || $request->hasFile('driving_license_back_path')) {
                    $staff->vehicleDetails()->updateOrCreate([], [
                        'vehicle_type' => $request->vehicle_type ?? optional($staff->vehicleDetails)->vehicle_type ?? 'other',
                        'vehicle_number' => $request->vehicle_number ?? optional($staff->vehicleDetails)->vehicle_number,
                        'driving_license_no' => $request->driving_license_no ?? optional($staff->vehicleDetails)->driving_license_no,
                        'driving_license_front_path' => $dlFront ?? optional($staff->vehicleDetails)->driving_license_front_path,
                        'driving_license_back_path' => $dlBack ?? optional($staff->vehicleDetails)->driving_license_back_path,
                    ]);
                }

                // 8. Police verification
                if ($request->filled('police_verification') || $request->filled('police_verification_status') || $request->hasFile('police_certificate')) {
                    $staff->policeVerification()->updateOrCreate([], [
                        'police_verification' => $request->police_verification ?? optional($staff->policeVerification)->police_verification ?? 'no',
                        'police_verification_status' => $request->police_verification_status ?? optional($staff->policeVerification)->police_verification_status ?? 'pending',
                        'police_certificate' => $policeCert ?? optional($staff->policeVerification)->police_certificate,
                    ]);
                }
            });
        } catch (\Exception $e) {
            report($e);

            return redirect()->back()
                ->withInput()
                ->withErrors(['error' => 'An error occurred while updating the staff data. Please try again.']);
        }

        if ($error = $this->syncPanelRole($staff, $request)) {
            return redirect()->back()->withInput()->with('error', $error);
        }

        return redirect()->route('staff.index')
            ->with('success', 'Staff updated successfully.');
    }

    public function assignRole(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|exists:roles,name',
        ]);

        $staff = Staff::find($id);

        if (! $staff) {
            return redirect()->route('roles.index')->with('error', 'Staff not found.');
        }

        $request->merge(['panel_role' => $request->name]);
        if ($error = $this->syncPanelRole($staff, $request)) {
            return redirect()->back()->with('error', $error);
        }

        return redirect()->route('roles.index')->with('success', 'Role assigned successfully.');
    }

    /**
     * Web-panel access role (the Spatie role that carries the permissions).
     * Only Super Admin, or staff allowed to edit roles, may change it; only Super Admin may hand out Super Admin.
     * Returns an error message, or null on success / nothing to do.
     */
    private function syncPanelRole(Staff $staff, Request $request): ?string
    {
        if (! $request->has('panel_role')) {
            return null;
        }

        $current = auth('staff_web')->user();
        $superAdmin = config('panel_permissions.super_admin_role', 'Super Admin');
        $isSuper = PanelPermission::isSuperAdmin($current);

        if (! $isSuper && ! PanelPermission::allows($current, 'Roles Edit')) {
            return null; // not allowed to change access roles: keep the existing one
        }

        $roleName = $request->input('panel_role') ?: null;
        if ($roleName && ! Role::where('name', $roleName)->where('guard_name', 'web')->exists()) {
            return 'Selected access role does not exist.';
        }

        $touchesSuper = $roleName === $superAdmin || $staff->hasRole($superAdmin);
        if ($touchesSuper && ! $isSuper) {
            return 'Only a Super Admin can give or remove the Super Admin role.';
        }

        $staff->syncRoles($roleName ? [$roleName] : []);

        return null;
    }

    public function approveTask(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'assignment_id' => 'required|exists:assigned_engineers,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();
        try {
            $assignment = AssignedEngineer::findOrFail($request->assignment_id);

            // Check if already approved
            if ($assignment->is_approved_by_engineer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Task has already been approved.',
                ], 422);
            }

            // Update approval status
            $assignment->update([
                'is_approved_by_engineer' => true,
                'engineer_approved_at' => now(),
            ]);

            DB::commit();
            activity()->performedOn($assignment)->causedBy(Auth::user())->log('Engineer approved the assigned task');

            return response()->json([
                'success' => true,
                'message' => 'Task approved successfully.',
                'approved_at' => $assignment->engineer_approved_at->format('d M Y, h:i A'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Task approval error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error approving task: ' . $e->getMessage(),
            ], 500);
        }
    }
}
