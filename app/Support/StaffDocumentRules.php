<?php

namespace App\Support;

use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Details the database needs before a staff document can be saved. Used by the Add Staff and
 * Edit Staff forms, so the person gets a message under the field instead of a database error.
 */
class StaffDocumentRules
{
    private const BANK = ['bank_acc_holder_name', 'bank_acc_number', 'bank_name', 'ifsc_code'];

    public static function for(Request $request, ?Staff $staff = null): array
    {
        $number = fn (bool $uploading, ?string $saved) => Rule::requiredIf($uploading && ! $saved);

        $rules = [
            'aadhar_number' => [$number($request->hasFile('aadhar_front_path') || $request->hasFile('aadhar_back_path'), $staff?->aadharDetails?->aadhar_number), 'nullable', 'string', 'max:20'],
            'pan_number' => [$number($request->hasFile('pan_card_front_path') || $request->hasFile('pan_card_back_path'), $staff?->panDetails?->pan_number), 'nullable', 'string', 'max:20'],
        ];

        // Bank details are saved as one record, so it is all four or none.
        foreach (self::BANK as $field) {
            $others = implode(',', [...array_diff(self::BANK, [$field]), 'passbook_pic']);
            $rules[$field] = ["required_with:{$others}", 'nullable', 'string', 'max:255'];
        }
        $rules['bank_acc_number'][] = Rule::unique('staff_bank_details', 'bank_acc_number')->ignore($staff?->id, 'staff_id');

        // Each of these numbers may belong to one staff member only.
        $rules['aadhar_number'][] = Rule::unique('staff_aadhar_details', 'aadhar_number')->ignore($staff?->id, 'staff_id');
        $rules['pan_number'][] = Rule::unique('staff_pan_card_details', 'pan_number')->ignore($staff?->id, 'staff_id');

        return $rules;
    }

    public static function messages(): array
    {
        return [
            'aadhar_number.required' => 'Enter the Aadhaar number before uploading Aadhaar documents.',
            'pan_number.required' => 'Enter the PAN number before uploading PAN documents.',
            'bank_acc_holder_name.required_with' => 'Enter the account holder name. All four bank details are needed.',
            'bank_acc_number.required_with' => 'Enter the account number. All four bank details are needed.',
            'bank_name.required_with' => 'Enter the bank name. All four bank details are needed.',
            'ifsc_code.required_with' => 'Enter the IFSC code. All four bank details are needed.',
            'aadhar_number.unique' => 'This Aadhaar number is already saved for another staff member.',
            'pan_number.unique' => 'This PAN number is already saved for another staff member.',
            'bank_acc_number.unique' => 'This bank account number is already saved for another staff member.',
        ];
    }
}
