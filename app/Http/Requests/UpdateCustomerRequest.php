<?php

namespace App\Http\Requests;

use App\Models\CustomerCompanyDetail;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $customerId = $this->route('id');

        return [
            // Personal
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20|unique:customers,phone,'.$customerId,
            'email' => 'required|email|unique:customers,email,'.$customerId,
            'dob' => 'nullable|date',
            'gender' => 'nullable|in:male,female,other',
            'customer_type' => 'nullable|in:ecommerce,amc,both,offline',
            'source_type' => 'nullable|in:ecommerce,admin_panel,app,call,walk_in,other',
            'profile' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
            'status' => 'nullable|in:active,inactive,blocked,suspended',
            'is_lead' => 'nullable|in:0,1',

            // Aadhar
            'aadhar_number' => 'nullable|required_with:aadhar_front_path,aadhar_back_path|string|max:12|unique:customer_aadhar_details,aadhar_number,'.($customerId ?? 'NULL').',customer_id',
            'aadhar_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'aadhar_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // PAN
            'pan_number' => 'nullable|required_with:pan_card_front_path,pan_card_back_path|string|max:10|unique:customer_pan_card_details,pan_number,'.($customerId ?? 'NULL').',customer_id',
            'pan_card_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'pan_card_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // Branches
            'branches' => 'required|array|min:1',
            'branches.*.id' => 'nullable|exists:customer_address_details,id',
            'branches.*.branch_name' => 'required|string|max:255',
            'branches.*.address1' => 'required|string|max:255',
            'branches.*.address2' => 'nullable|string|max:255',
            'branches.*.city' => 'required|string|max:255',
            'branches.*.state' => 'required|string|max:255',
            'branches.*.country' => 'required|string|max:255',
            'branches.*.pincode' => 'required|string|max:20',
            'is_primary' => 'nullable|integer',

            // Company
            'company_name' => 'nullable|string|max:255|unique:customer_company_details,company_name,'.($customerId ?? 'NULL').',customer_id',
            'comp_address1' => 'nullable|string|max:255',
            'comp_address2' => 'nullable|string|max:255',
            'comp_city' => 'nullable|string|max:255',
            'comp_state' => 'nullable|string|max:255',
            'comp_country' => 'nullable|string|max:255',
            'comp_pincode' => 'nullable|string|max:20',
            'gst_no' => [
                'nullable', 'string', 'max:50', 'unique:customer_company_details,gst_no,'.($customerId ?? 'NULL').',customer_id',
                // An old number that is not changed must not block other edits.
                function ($attribute, $value, $fail) use ($customerId) {
                    if (! preg_match('/^[0-9]{2}[A-Z0-9]{13}$/i', $value) && CustomerCompanyDetail::where('customer_id', $customerId)->value('gst_no') !== $value) {
                        $fail('Enter a valid 15-character GST number, e.g. 27ABCDE1234F1Z5.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'aadhar_number.unique' => 'Aadhar number has already been taken.',
            'pan_number.unique' => 'PAN number has already been taken.',
            'gst_no.unique' => 'GST number has already been taken.',
            'company_name.unique' => 'Company name has already been taken.',
            'phone.unique' => 'Phone number has already been taken.',
            'aadhar_number.required_with' => 'Aadhar number is required when an Aadhar image is uploaded.',
            'aadhar_number.max' => 'Aadhar number must not be longer than 12 digits (without spaces).',
            'pan_number.required_with' => 'PAN number is required when a PAN image is uploaded.',
            'pan_number.max' => 'PAN number must not be longer than 10 characters.',
        ];
    }
}
