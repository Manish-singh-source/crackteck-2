<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerRequest extends FormRequest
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
        return [
            // Personal
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20|unique:customers,phone',
            'email' => 'required|email|unique:customers,email',
            // CRM-created customers must receive credentials for email/password login.
            // Keep this optional for the separate e-commerce customer form, which does
            // not currently collect a password.
            'password' => $this->routeIs('customer.store')
                ? 'required|string|min:8|confirmed'
                : 'nullable|string|min:8|confirmed',
            'dob' => 'nullable|date|before:' . now()->subYears(18)->format('Y-m-d'),
            'gender' => 'nullable|in:male,female,other',
            'customer_type' => 'nullable|in:ecommerce,amc,both,offline',
            'source_type' => 'required|in:ecommerce,admin_panel,app,call,walk_in,other',
            'status' => 'nullable|in:active,inactive,blocked,suspended',
            'profile' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'is_lead' => 'nullable|in:0,1',

            // Aadhar
            'aadhar_number' => 'nullable|required_with:aadhar_front_path,aadhar_back_path|string|max:12|unique:customer_aadhar_details,aadhar_number',
            'aadhar_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'aadhar_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // PAN
            'pan_number' => 'nullable|required_with:pan_card_front_path,pan_card_back_path|string|max:10|unique:customer_pan_card_details,pan_number',
            'pan_card_front_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'pan_card_back_path' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',

            // Branches
            'branches' => 'required|array|min:1',
            'branches.*.branch_name' => 'required|string|max:255',
            'branches.*.address1' => 'required|string|max:255',
            'branches.*.address2' => 'nullable|string|max:255',
            'branches.*.city' => 'required|string|max:255',
            'branches.*.state' => 'required|string|max:255',
            'branches.*.country' => 'required|string|max:255',
            'branches.*.pincode' => 'required|string|max:20',
            'is_primary' => 'required|integer',

            // Company
            'company_name' => 'nullable|string|max:255|unique:customer_company_details,company_name',
            'comp_address1' => 'nullable|string|max:255',
            'comp_address2' => 'nullable|string|max:255',
            'comp_city' => 'nullable|string|max:255',
            'comp_state' => 'nullable|string|max:255',
            'comp_country' => 'nullable|string|max:255',
            'comp_pincode' => 'nullable|string|max:20',
            'gst_no' => 'nullable|string|max:50|unique:customer_company_details,gst_no',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'First name is required.',
            'last_name.required' => 'Last name is required.',
            'phone.required' => 'Phone number is required.',
            'aadhar_number.unique' => 'Aadhar number has already been taken.',
            'pan_number.unique' => 'PAN number has already been taken.',
            'gst_no.unique' => 'GST number has already been taken.',
            'company_name.unique' => 'Company name has already been taken.',
            'phone.unique' => 'Phone number has already been taken.',
            'aadhar_number.required_with' => 'Aadhar number is required when an Aadhar image is uploaded.',
            'aadhar_number.max' => 'Aadhar number must not be longer than 12 digits (without spaces).',
            'pan_number.required_with' => 'PAN number is required when a PAN image is uploaded.',
            'pan_number.max' => 'PAN number must not be longer than 10 characters.',
            'email.required' => 'Email is required.',
            'email.email' => 'Email must be a valid email address.',
            'email.unique' => 'Email has already been taken.',
            'password.required' => 'A password is required for customer login.',
            'password.min' => 'Password must be at least 8 characters long.',
            'password.confirmed' => 'Password confirmation does not match.',
            'dob.before' => 'The user must be at least 18 years old.',
            'source_type.required' => 'Source type is required.',

            'branches.required' => 'At least one branch is required.',
            'branches.*.branch_name.required' => 'Branch name is required.',
            'branches.*.address1.required' => 'Branch address is required.',
            'branches.*.city.required' => 'Branch city is required.',
            'branches.*.state.required' => 'Branch state is required.',
            'branches.*.country.required' => 'Branch country is required.',
            'branches.*.pincode.required' => 'Branch pincode is required.',
            'is_primary.required' => 'Primary branch is required.',
        ];
    }
}
