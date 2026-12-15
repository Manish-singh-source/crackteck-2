<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuotationResource extends JsonResource
{
    public function toArray(Request $request): array
    {

        $quotation = $this->relationLoaded('quotation') ? $this->quotation : null;
        $products = $quotation?->relationLoaded('products') ? $quotation->products : null;
        $messages = $quotation?->relationLoaded('messages') ? $quotation->messages : null;
        $amcDetail = $quotation?->relationLoaded('amcDetail') ? $quotation->amcDetail->first() : null;
        $customer = $this->relationLoaded('customer') ? $this->customer : null;

        $status = 'pending';
        if ($quotation?->status == 'sent') {
            $status = 'pending';
        } elseif ($quotation?->status == 'accepted') {
            $status = 'accepted';
        } elseif ($quotation?->status == 'rejected') {
            $status = 'rejected';
        } elseif ($quotation?->status == 'converted') {
            $status = 'converted';
        }

        return [
            'id' => $quotation?->id,
            'quote_id' => $quotation?->id ?? null,
            'lead_id' => $this->id ?? null,
            'audit_assignment_id' => $quotation?->audit_assignment_id,

            'lead_number' => $this->lead_number ?? null,
            'customer_name' => $customer?->first_name ?? null,
            'phone' => $customer?->phone ?? null,
            'email' => $customer?->email ?? null,

            'quote_number' => $quotation?->quote_number ?? null,
            'quote_date' => $quotation?->quote_date ?? null,
            'expiry_date' => $quotation?->expiry_date ?? null,
            'sent_at' => $quotation?->sent_at ?? null,
            'accepted_at' => $quotation?->accepted_at ?? null,
            'total_items' => $quotation?->products_count ?? ($products ? $products->count() : null),
            'subtotal' => $quotation?->subtotal ?? null,
            'discount_amount' => $quotation?->discount_amount ?? null,
            'tax_amount' => $quotation?->tax_amount ?? null,
            'total_amount' => $quotation?->total_amount ?? null,
            'notes' => $quotation?->notes ?? null,
            'terms_conditions' => $quotation?->terms_conditions ?? null,
            'pdf_url' => $quotation?->quote_document_path ? asset($quotation->quote_document_path) : null,
            'pdf_download_url' => $quotation?->id ? url('api/v1/service-request-quotations/' . $quotation->id . '/pdf') : null,
            'status' => $status,
            'amc_data' => $amcDetail ? [
                'amc_plan_id' => $amcDetail->amc_plan_id,
                'plan_name' => $amcDetail->amcPlan?->plan_name,
                'plan_duration' => $amcDetail->plan_duration,
                'plan_start_date' => $amcDetail->plan_start_date,
                'plan_end_date' => $amcDetail->plan_end_date,
                'priority_level' => $amcDetail->priority_level,
                'total_amount' => $amcDetail->total_amount,
                'additional_notes' => $amcDetail->additional_notes,
            ] : null,

            'products' => $products ? $products->map(function ($product) {
                return [
                    'id' => $product->id,
                    'audit_device_id' => $product->audit_device_id,
                    'name' => $product->name ?? null,
                    'type' => $product->type ?? null,
                    'device_type' => $product->device_type ?? null,
                    'model_no' => $product->model_no ?? null,
                    'serial_number' => $product->serial_number ?? null,
                    'os_version' => $product->os_version ?? null,
                    'sku' => $product->sku ?? null,
                    'hsn' => $product->hsn ?? null,
                    'purchase_date' => $product->purchase_date ?? null,
                    'brand' => $product->brand ?? null,
                    'description' => $product->description ?? null,
                    'existing_issues' => $product->existing_issues ?? null,
                    'amc_category' => $product->amc_category ?? null,
                    'warranty_status' => $product->warranty_status ?? null,
                    'warranty_type' => $product->warranty_type ?? null,
                    'warranty_start_date' => optional($product->warranty_start_date)->format('Y-m-d'),
                    'warranty_expiry_date' => optional($product->warranty_expiry_date)->format('Y-m-d'),
                    'warranty_provider' => $product->warranty_provider ?? null,
                    'warranty_ref_number' => $product->warranty_ref_number ?? null,
                    'quantity' => $product->quantity ?? 1,
                    'unit_price' => $product->unit_price ?? 0,
                    'discount_per_unit' => $product->discount_per_unit ?? 0,
                    'tax_rate' => $product->tax_rate ?? 0,
                    'line_total' => $product->line_total ?? 0,
                    'barcode_value' => $product->barcode_value ?? null,
                    'barcode_image_url' => $product->barcode_image_url ? asset($product->barcode_image_url) : null,
                    'barcode_type' => $product->barcode_type ?? null,
                    'images' => $product->images ?? null,
                ];
            }) : [],

            'messages' => $messages ? $messages->map(function ($msg) {
                return [
                    'id' => $msg->id,
                    'sender_type' => $msg->sender_type,
                    'sender_name' => $msg->sender_name,
                    'message' => $msg->message,
                    'created_at' => $msg->created_at?->toIso8601String(),
                ];
            }) : [],
        ];
    }
}
