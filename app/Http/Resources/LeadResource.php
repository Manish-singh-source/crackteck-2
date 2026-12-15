<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $customer = $this->relationLoaded('customer') ? $this->customer : null;
        $company = $this->relationLoaded('companyDetails') ? $this->companyDetails : null;
        $staff = $this->relationLoaded('staff') ? $this->staff : null;
        $address = $this->relationLoaded('customerAddress') ? $this->customerAddress : null;
        $quotation = $this->relationLoaded('quotation') ? $this->quotation : null;
        $auditAssignments = $this->relationLoaded('auditAssignments') ? $this->auditAssignments : null;
        $latestAudit = $this->relationLoaded('latestAuditAssignment') ? $this->latestAuditAssignment : null;
        $amc = $this->relationLoaded('amcs') ? $this->amcs : null;

        $decodedNotes = is_string($this->notes) ? json_decode($this->notes, true) : $this->notes;

        return [
            'id' => $this->id,
            'lead_number' => $this->lead_number,
            'customer_id' => $this->customer_id,
            'customer_address_id' => $this->customer_address_id,
            'staff_id' => $this->staff_id,
            'amc_id' => $this->amc_id,

            'name' => $customer
                ? trim($customer->first_name.' '.$customer->last_name)
                : null,

            'phone' => $customer?->phone,
            'email' => $customer?->email,
            'dob' => $customer?->dob,
            'gender' => $customer?->gender,

            'company_name' => $company?->company_name,
            'industry_type' => $company?->industry_type,

            'designation' => $this->designation,
            'source' => $this->source,
            'requirement_type' => $this->requirement_type,
            'budget_range' => $this->budget_range,
            'estimated_value' => $this->estimated_value,
            'urgency' => $this->urgency,
            'status' => $this->status,
            'notes' => $this->notes,
            'parsed_notes' => is_array($decodedNotes) ? $decodedNotes : null,

            'staff' => $staff ? [
                'id' => $staff->id,
                'name' => trim(($staff->first_name ?? '').' '.($staff->last_name ?? '')),
                'phone' => $staff->phone,
                'email' => $staff->email,
                'staff_role' => $staff->staff_role,
            ] : null,

            'customer_address' => $address ? [
                'id' => $address->id,
                'branch_name' => $address->branch_name,
                'address1' => $address->address1,
                'address2' => $address->address2,
                'city' => $address->city,
                'state' => $address->state,
                'country' => $address->country,
                'pincode' => $address->pincode,
            ] : null,

            'latest_audit' => $latestAudit ? [
                'id' => $latestAudit->id,
                'field_executive_id' => $latestAudit->field_executive_id,
                'status' => $latestAudit->status,
                'scheduled_date' => optional($latestAudit->scheduled_date)->format('Y-m-d'),
                'submitted_at' => optional($latestAudit->submitted_at)->toIso8601String(),
            ] : null,

            'audits' => $auditAssignments ? $auditAssignments->map(fn ($audit) => [
                'id' => $audit->id,
                'field_executive_id' => $audit->field_executive_id,
                'status' => $audit->status,
                'scheduled_date' => optional($audit->scheduled_date)->format('Y-m-d'),
                'submitted_at' => optional($audit->submitted_at)->toIso8601String(),
            ])->values() : [],

            'quotation' => $quotation ? [
                'id' => $quotation->id,
                'quote_number' => $quotation->quote_number,
                'status' => $quotation->status,
                'total_amount' => $quotation->total_amount,
                'pdf_url' => $quotation->quote_document_path ? asset($quotation->quote_document_path) : null,
            ] : null,

            'amc' => $amc ? [
                'id' => $amc->id,
                'request_id' => $amc->request_id,
                'amc_type' => $amc->amc_type,
                'status' => $amc->status,
                'payment_amount' => $amc->payment_amount,
            ] : null,

            'created_at' => optional($this->created_at)->toDateTimeString(),
            'updated_at' => optional($this->updated_at)->toDateTimeString(),
        ];
    }
}
