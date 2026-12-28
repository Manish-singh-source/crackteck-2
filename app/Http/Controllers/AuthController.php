<?php

namespace App\Http\Controllers;

use App\Helpers\FileUpload;
use App\Models\User;
use App\Models\Staff;
use App\Models\StaffAadharDetail;
use App\Models\StaffPanCardDetail;
use App\Models\StaffBankDetail;
use App\Services\Fast2smsService;
use App\Support\PanelPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    //
    public function login()
    {
        return view('login');
    }

    // public function loginStore(Request $request)
    // {
    //     $credentials = $request->only('email', 'password');

    //     $request->validate([
    //         'email' => 'required|email',
    //         'password' => 'required',
    //     ]);

    //     if (Auth::attempt($credentials)) {
    //         $request->session()->regenerate();

    //         return redirect()->intended('demo/crm/index');
    //     } elseif (Auth::guard('staff_web')->attempt($credentials)) {
    //         $request->session()->regenerate();

    //         return redirect()->intended('demo/crm/index');
    //     }

    //     return back()->withErrors([
    //         'email' => 'The provided credentials do not match.',
    //     ]);
    // }

    public function loginStore(Request $request)
    {
        // Check if this is a phone login
        if ($request->has('login_type') && $request->login_type == 'phone') {
            $request->validate([
                'phone' => 'required|digits:10',
                'otp' => 'required|digits:4',
            ]);

            // Find staff by phone number
            $staff = Staff::where('phone', $request->phone)->first();

            if (!$staff) {
                return back()->withErrors([
                    'phone' => 'Phone number not found.',
                ])->withInput();
            }

            if (! $staff->canSignIn()) {
                return back()->withErrors(['phone' => Staff::NO_ACCESS_MESSAGE])->withInput();
            }

            // Check if OTP is valid and not expired
            if ($staff->otp != $request->otp) {
                return back()->withErrors([
                    'otp' => 'Invalid OTP.',
                ])->withInput();
            }

            if (!$staff->otp_expiry || $staff->otp_expiry < now()) {
                return back()->withErrors([
                    'otp' => 'OTP has expired. Please request a new OTP.',
                ])->withInput();
            }

            // Clear OTP after successful verification
            $staff->update([
                'otp' => null,
                'otp_expiry' => null,
            ]);

            // Login the staff
            Auth::guard('staff_web')->login($staff);
            $request->session()->regenerate();

            return $this->redirectToStaffLanding();
        }

        // Regular email/password login
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::guard('staff_web')->validate($credentials)
            && ! Auth::guard('staff_web')->getLastAttempted()->canSignIn()) {
            return back()->withErrors(['email' => Staff::NO_ACCESS_MESSAGE])->onlyInput('email');
        }

        if (Auth::guard('staff_web')->attempt($credentials)) {
            $request->session()->regenerate();

            return $this->redirectToStaffLanding();
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match.',
        ])->onlyInput('email');
    }

    /** Send staff to the first panel page their assigned role can open. */
    private function redirectToStaffLanding()
    {
        foreach (['CRM', 'Warehouse', 'E-commerce'] as $panel) {
            if ($landing = PanelPermission::firstAllowedRoute($panel)) {
                return redirect()->route($landing);
            }
        }

        // Keep the normal destination for accounts with no configured panel
        // permissions; the permission middleware will show the correct 403.
        return redirect()->intended('demo/crm/index');
    }

    public function sendOtp(Request $request)
    {
        $request->validate([
            'phone' => 'required|digits:10',
        ]);

        // Check if phone exists in staff table
        $staff = Staff::where('phone', $request->phone)->first();

        if (!$staff) {
            return response()->json([
                'success' => false,
                'message' => 'Phone number not found in our records.',
            ], 422);
        }

        if (! $staff->canSignIn()) {
            return response()->json(['success' => false, 'message' => Staff::NO_ACCESS_MESSAGE], 403);
        }

        // Generate 4-digit OTP
        $otp = rand(1000, 9999);

        // OTP expires in 10 minutes
        $otpExpiry = now()->addMinutes(10);

        // Save OTP to staff table
        $staff->update([
            'otp' => $otp,
            'otp_expiry' => $otpExpiry,
        ]);

        // Send real SMS via Fast2SMS
        $smsService = new Fast2smsService();
        $smsResponse = $smsService->sendOtp($staff->phone, (string) $otp);

        Log::info("Staff Login OTP for {$staff->phone}: {$otp}", [
            'sms_success' => $smsResponse['success'] ?? false,
            'sms_message' => $smsResponse['message'] ?? '',
        ]);

        if (!($smsResponse['success'] ?? false)) {
            Log::error("Fast2SMS OTP delivery failed for {$staff->phone}: " . ($smsResponse['message'] ?? 'Unknown error'));

            return response()->json([
                'success' => false,
                'message' => 'Failed to send SMS: ' . ($smsResponse['message'] ?? 'SMS gateway error. Please try again.'),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP sent successfully to your mobile number via SMS.',
        ]);
    }

    public function signup()
    {
        return view('signup');
    }

    public function profile()
    {
        $users = Auth::user();

        return view('/crm/profile', compact('users'));
    }

    public function updateProfile(Request $request)
    {
        $staff = Auth::guard('staff_web')->user();

        // Validate the request
        $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|digits:10|unique:staff,phone,' . $staff->id,
            'email' => 'required|email|unique:staff,email,' . $staff->id,
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $profileData = [
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'phone' => $request->phone,
            'email' => $request->email,
        ];

        if ($request->hasFile('avatar')) {
            $profileData['avatar'] = FileUpload::updateFileUpload(
                $request->file('avatar'),
                (string) $staff->avatar,
                'uploads/crm/staff/avatars/'
            );
        }

        $staff->update($profileData);

        return redirect()->route('profile')->with('success', 'Profile updated successfully!');
    }

    public function updateProfileDocuments(Request $request)
    {
        $staff = Auth::guard('staff_web')->user();

        $request->validate([
            'bank_acc_holder_name' => 'nullable|string|max:255',
            'bank_acc_number' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'ifsc_code' => 'nullable|string|max:50',
            'aadhar_number' => 'nullable|string|max:12',
            'pan_number' => 'nullable|string|max:10',
            'passbook_pic' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'qualification_certifications' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'address_proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'aadhar_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'aadhar_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'pan_card_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'pan_card_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'driving_license_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'driving_license_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'police_certificate' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        // Typed details are saved with or without a file. A field left empty keeps what is already saved.
        $bank = $staff->bankDetails;
        $bankData = [];
        foreach (['bank_acc_holder_name', 'bank_acc_number', 'bank_name', 'ifsc_code'] as $field) {
            $bankData[$field] = $request->input($field) ?: $bank?->{$field};
        }
        $savingBank = $request->hasFile('passbook_pic') || $request->anyFilled(array_keys($bankData));
        if ($savingBank && count(array_filter($bankData)) < count($bankData)) {
            return redirect()->route('profile')->withErrors(['passbook_pic' => 'Enter all four bank details (holder name, account number, bank name, IFSC code).'])->withInput();
        }
        if ($savingBank && StaffBankDetail::where('bank_acc_number', $bankData['bank_acc_number'])->where('staff_id', '!=', $staff->id)->exists()) {
            return redirect()->route('profile')->withErrors(['bank_acc_number' => 'This bank account number is already saved for another staff member.'])->withInput();
        }

        $aadharNumber = $request->input('aadhar_number') ?: $staff->aadharDetails?->aadhar_number;
        if (($request->hasFile('aadhar_front_path') || $request->hasFile('aadhar_back_path')) && ! $aadharNumber) {
            return redirect()->route('profile')->withErrors(['aadhar_number' => 'Enter the Aadhaar number before uploading Aadhaar documents.'])->withInput();
        }

        $panNumber = $request->input('pan_number') ?: $staff->panDetails?->pan_number;
        if (($request->hasFile('pan_card_front_path') || $request->hasFile('pan_card_back_path')) && ! $panNumber) {
            return redirect()->route('profile')->withErrors(['pan_number' => 'Enter the PAN number before uploading PAN documents.'])->withInput();
        }

        if ($request->filled('aadhar_number') && StaffAadharDetail::where('aadhar_number', $aadharNumber)->where('staff_id', '!=', $staff->id)->exists()) {
            return redirect()->route('profile')->withErrors(['aadhar_number' => 'This Aadhaar number is already saved for another staff member.'])->withInput();
        }
        if ($request->filled('pan_number') && StaffPanCardDetail::where('pan_number', $panNumber)->where('staff_id', '!=', $staff->id)->exists()) {
            return redirect()->route('profile')->withErrors(['pan_number' => 'This PAN number is already saved for another staff member.'])->withInput();
        }

        if ($savingBank) {
            if ($request->hasFile('passbook_pic')) {
                $bankData['passbook_pic'] = FileUpload::updateFileUpload(
                    $request->file('passbook_pic'),
                    (string) $bank?->passbook_pic,
                    'uploads/crm/staff/passbookPic/'
                );
            }
            $staff->bankDetails()->updateOrCreate(['staff_id' => $staff->id], $bankData);
        }

        $workSkillDocuments = [];
        foreach (['qualification_certifications' => 'uploads/crm/staff/qualification_certifications/', 'address_proof' => 'uploads/crm/staff/address_proof/'] as $field => $path) {
            if ($request->hasFile($field)) {
                $workSkillDocuments[$field] = FileUpload::updateFileUpload(
                    $request->file($field),
                    (string) $staff->workSkills?->{$field},
                    $path
                );
            }
        }
        if ($workSkillDocuments !== []) {
            $staff->workSkills()->updateOrCreate(['staff_id' => $staff->id], $workSkillDocuments);
        }

        $identityDocuments = [];
        foreach (['aadhar_front_path' => 'uploads/crm/staff/aadhar/', 'aadhar_back_path' => 'uploads/crm/staff/aadhar/'] as $field => $path) {
            if ($request->hasFile($field)) {
                $identityDocuments[$field] = FileUpload::updateFileUpload(
                    $request->file($field),
                    (string) $staff->aadharDetails?->{$field},
                    $path
                );
            }
        }
        if ($identityDocuments !== [] || $request->filled('aadhar_number')) {
            $identityDocuments['aadhar_number'] = $aadharNumber;
            $staff->aadharDetails()->updateOrCreate(['staff_id' => $staff->id], $identityDocuments);
        }

        $panDocuments = [];
        foreach (['pan_card_front_path' => 'uploads/crm/staff/pan/', 'pan_card_back_path' => 'uploads/crm/staff/pan/'] as $field => $path) {
            if ($request->hasFile($field)) {
                $panDocuments[$field] = FileUpload::updateFileUpload(
                    $request->file($field),
                    (string) $staff->panDetails?->{$field},
                    $path
                );
            }
        }
        if ($panDocuments !== [] || $request->filled('pan_number')) {
            $panDocuments['pan_number'] = $panNumber;
            $staff->panDetails()->updateOrCreate(['staff_id' => $staff->id], $panDocuments);
        }

        $vehicleDocuments = [];
        foreach (['driving_license_front_path' => 'uploads/crm/staff/drivingLicense/', 'driving_license_back_path' => 'uploads/crm/staff/drivingLicense/'] as $field => $path) {
            if ($request->hasFile($field)) {
                $vehicleDocuments[$field] = FileUpload::updateFileUpload(
                    $request->file($field),
                    (string) $staff->vehicleDetails?->{$field},
                    $path
                );
            }
        }
        if ($vehicleDocuments !== []) {
            $staff->vehicleDetails()->updateOrCreate(['staff_id' => $staff->id], $vehicleDocuments);
        }

        if ($request->hasFile('police_certificate')) {
            $staff->policeVerification()->updateOrCreate(
                ['staff_id' => $staff->id],
                ['police_certificate' => FileUpload::updateFileUpload(
                    $request->file('police_certificate'),
                    (string) $staff->policeVerification?->police_certificate,
                    'uploads/crm/staff/policeCertificate/'
                )]
            );
        }

        return redirect()->route('profile')->with('success', 'Details and documents saved successfully!');
    }

    public function updatePassword(Request $request)
    {
        $staff = Auth::guard('staff_web')->user();

        // Check if staff has old password
        if ($staff->password) {
            // Validate with old password
            $request->validate([
                'old_password' => 'required|string',
                'new_password' => 'required|string|min:6|different:old_password',
                'new_password_confirmation' => 'required|string|same:new_password',
            ]);

            // Verify old password
            if (!Hash::check($request->old_password, $staff->password)) {
                return redirect()->route('profile')->with('error', 'Old password is incorrect.');
            }
        } else {
            // No old password, just validate new password
            $request->validate([
                'new_password' => 'required|string|min:6',
                'new_password_confirmation' => 'required|string|same:new_password',
            ]);
        }
        // dd($staff);

        // $staff = Staff::find($staff->id);

        // Update password
        $staff->update([
            'password' => Hash::make($request->new_password),
        ]);

        // Logout the user after password change
        Auth::guard('staff_web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Password changed successfully! Please login with your new password.');
    }

    public function register(Request $request)
    {
        $request->validate([
            'firstname' => 'required|string|max:255',
            'lastname' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|string|email|unique:staff,email',
            'password' => 'required|string|min:6',
        ]);

        $staff = new Staff();
            $nextNumber = (Staff::max('id') ?? 0) + 1;
            $staffCode = 'STF' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
            $staff->staff_code = $staffCode;

        Staff::create([
            'staff_code' => $staffCode,
            'first_name' => $request->firstname,
            'last_name' => $request->lastname,
            'phone' => $request->phone,
            'staff_role' => 'staff',
            'email' => $request->email,
            'email_verified_at' => now(),
            'password' => Hash::make($request->password),
            'status' => 'active',
        ]);

        return redirect()->route('login')->with('success', 'Registration successful. Please login.');
    }

    public function recover_password()
    {
        // Redirect to new password reset system
        return redirect()->route('password.forgot', ['source' => 'staff']);
    }

    public function logout(Request $request)
    {
        if (Auth::logout() || Auth::guard('staff_web')->logout()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login');
    }
}
