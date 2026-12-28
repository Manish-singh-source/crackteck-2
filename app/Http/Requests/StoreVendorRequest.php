<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVendorRequest extends FormRequest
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
            'company_name' => 'nullable|string|max:255',
            'first_name' => 'required|min:3',
            'last_name' => 'required|min:3',
            'phone' => 'required|digits:10',
            'email' => 'required|email|unique:vendors,email',
            'address1' => 'required|min:3',
            'address2' => 'nullable',
            'city' => 'required',
            'state' => 'required',
            'country' => 'required',
            'pincode' => 'required|digits:6',
            'pan_no' => 'nullable|unique:vendors,pan_no',
            'gst_no' => 'nullable|unique:vendors,gst_no',
            'remarks' => 'nullable|string|max:1000',
            'status' => 'required|in:inactive,active',
        ];
    }

    public function messages(): array
    {
        return ['gst_no.unique' => 'A vendor with this GST number already exists.', 'pan_no.unique' => 'A vendor with this PAN already exists.', 'email.unique' => 'A vendor with this email already exists.'];
    }
}
