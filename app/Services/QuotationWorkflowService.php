<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\Amc;
use App\Models\AmcPlan;
use App\Models\AmcProduct;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationMessage;
use App\Models\QuotationProduct;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Milon\Barcode\DNS1D;

class QuotationWorkflowService
{
    public function sendToCustomer(Quotation $quotation): Quotation
    {
        $quotation->loadMissing('leadDetails.customer');

        $quotation->update([
            // Sending an accepted quotation again must not undo the customer's acceptance.
            'status'  => in_array($quotation->status, ['accepted', 'converted'], true) ? $quotation->status : 'sent',
            'sent_at' => $quotation->sent_at ?? now(),
        ]);

        if ($quotation->leadDetails && ! in_array($quotation->leadDetails->status, ['won', 'lost'])) {
            $quotation->leadDetails->update(['status' => 'proposal']);
        }

        $this->generateQuotationPdf($quotation);

        $customer = $quotation->leadDetails?->customer;
        if ($customer) {
            $title = 'New Quotation Received';
            $body  = "Quotation {$quotation->quote_number} is ready for your review.";
            $this->notifyCustomer($customer, $title, $body, [
                'category'     => 'quotation',
                'type'         => 'quotation_sent',
                'quotation_id' => (string) $quotation->id,
                'quote_number' => (string) $quotation->quote_number,
                'url'          => route('my-account-quotations.view', $quotation->id),
            ]);
        }

        return $quotation->fresh(['products', 'amcDetail', 'leadDetails.customer', 'messages']);
    }

    public function acceptByCustomer(Quotation $quotation, ?Customer $customer = null, ?string $message = null): Quotation
    {
        $amc = null;
        DB::transaction(function () use ($quotation, $customer, $message, &$amc) {
            $quotation->loadMissing('products.auditDevice', 'amcDetail.amcPlan', 'leadDetails.customer', 'leadDetails.staff');

            $quotation->update([
                'status'      => 'accepted',
                'accepted_at' => $quotation->accepted_at ?? now(),
            ]);

            $this->ensureBarcodesForQuotation($quotation);
            $amc = $this->createAmcFromAcceptedQuotation($quotation);

            if ($quotation->leadDetails) {
                $leadUpdates = ['status' => 'won'];
                if ($amc && ! $quotation->leadDetails->amc_id) {
                    $leadUpdates['amc_id'] = $amc->id;
                }
                $quotation->leadDetails->update($leadUpdates);
            }

            if (filled($message)) {
                $this->createMessageRecord(
                    $quotation,
                    'customer',
                    $customer?->id ?? $quotation->leadDetails?->customer_id,
                    $this->formatCustomerName($customer ?? $quotation->leadDetails?->customer),
                    trim($message)
                );
            }
        });

        $this->notifyStaff(
            $quotation,
            'Quotation Approved',
            "Customer approved quotation {$quotation->quote_number}.",
            'quotation_accepted'
        );

        // Row 217: hand the won deal over to operations (never blocks the acceptance).
        try {
            app(SalesHandoverService::class)->fromQuotation($quotation->fresh(), $amc?->id);
        } catch (\Throwable $e) {
            report($e);
        }

        return $quotation->fresh(['products.auditDevice', 'leadDetails.amcs', 'messages']);
    }

    public function createAmcFromAcceptedQuotation(Quotation $quotation): ?Amc
    {
        $quotation->loadMissing('leadDetails.customer', 'products.auditDevice', 'amcDetail.amcPlan');
        $lead = $quotation->leadDetails;

        if (! $lead || ! $lead->customer_id) {
            return null;
        }

        $existingAmc = $lead->amc_id ? Amc::with(['amcProducts', 'amcScheduleMeetings'])->find($lead->amc_id) : null;
        if ($existingAmc && $existingAmc->status === 'active' && $existingAmc->request_source === 'lead_won') {
            return $existingAmc;
        }

        $leadNotes = is_string($lead->notes)
            ? json_decode($lead->notes, true)
            : (is_array($lead->notes) ? $lead->notes : []);
        $leadNotes = is_array($leadNotes) ? $leadNotes : [];

        $amcDetail = $quotation->amcDetail->first();

        // Products quoted from a service / remote support case: a product sale, never an AMC contract.
        if ($quotation->service_request_id && ! $amcDetail?->amc_plan_id) {
            return null;
        }

        // Only AMC deals become an AMC. A product sale (e.g. 5 laptops) or a non-AMC service lead
        // that carries no AMC plan on the quotation is just a won lead, not an active contract.
        $category = $leadNotes['lead_category'] ?? null;
        $serviceType = $leadNotes['service']['type'] ?? null;
        $isNonAmcDeal = $category === 'product' || ($category === 'service' && filled($serviceType) && $serviceType !== 'amc');
        if ($isNonAmcDeal && ! $amcDetail?->amc_plan_id && ! $existingAmc) {
            return null;
        }

        $amcPlanId = $amcDetail?->amc_plan_id ?? ($leadNotes['amc_plan_id'] ?? $existingAmc?->amc_plan_id);
        $amcPlan   = $amcPlanId ? AmcPlan::find($amcPlanId) : null;

        $amcType = ($leadNotes['amc_type'] ?? null) === 'remote' || $amcPlan?->support_type === 'remote'
            ? 'remote'
            : 'onsite';

        $requestDate = $amcDetail?->plan_start_date
            ? Carbon::parse($amcDetail->plan_start_date)->toDateString()
            : (! empty($leadNotes['preferred_start_date'])
                ? Carbon::parse($leadNotes['preferred_start_date'])->toDateString()
                : now()->toDateString());

        $totalAmount = (float) ($amcDetail?->total_amount ?: $quotation->total_amount ?: ($amcPlan?->total_cost ?? 0));

        $amcAttributes = [
            'service_type'        => 'amc',
            'amc_type'            => $amcType,
            'customer_id'         => $lead->customer_id,
            'customer_address_id' => $lead->customer_address_id,
            'amc_plan_id'         => $amcPlan?->id,
            'request_date'        => $requestDate,
            'request_source'      => 'lead_won',
            'status'              => 'active',
            'payment_status'      => 'pending',
            'payment_amount'      => (int) round($totalAmount),
            'payment_currency'    => $quotation->currency ?? 'INR',
            'created_by'          => $quotation->staff_id ?? $lead->staff_id,
        ];

        if ($existingAmc) {
            $existingAmc->update($amcAttributes);
            $amc = $existingAmc->fresh(['amcProducts', 'amcScheduleMeetings']);
        } else {
            $amc = Amc::create(array_merge(['request_id' => 'SR-' . strtoupper(uniqid())], $amcAttributes));
        }

        // Schedule periodic AMC visits when plan defines visits and none were created yet
        if ($amcPlan && (int) $amcPlan->total_visits > 0 && $amc->amcScheduleMeetings()->count() === 0) {
            $duration    = max(1, (int) ($amcDetail?->plan_duration ?: $amcPlan->duration ?: 12));
            foreach (AmcSchedule::datesAfter(Carbon::parse($requestDate), $duration, (int) $amcPlan->total_visits, Carbon::parse($requestDate)->addMonths($duration)->subDay()) as $i => $visitDate) {
                $amc->amcScheduleMeetings()->create(['amc_id' => $amc->id, 'scheduled_at' => $visitDate, 'visits_count' => $i + 1, 'status' => 'scheduled']);
            }
        }

        // Replace placeholder inquiry products with final audited/quoted products + barcodes
        if ($quotation->products->isNotEmpty()) {
            if ($existingAmc) {
                $amc->amcProducts()->delete();
            }

            foreach ($quotation->products as $product) {
                $auditDevice = $product->auditDevice;
                $descParts = array_filter([
                    $product->description,
                    $auditDevice?->os_version ? 'OS: ' . $auditDevice->os_version : ($product->os_version ? 'OS: ' . $product->os_version : null),
                    $auditDevice?->installed_software ? 'Software: ' . $auditDevice->installed_software : null,
                    $auditDevice?->existing_issues ? 'Issues: ' . $auditDevice->existing_issues : ($product->existing_issues ? 'Issues: ' . $product->existing_issues : null),
                    $product->barcode_value ? 'Barcode: ' . $product->barcode_value : null,
                ]);

                $images = $product->images;
                if (empty($images) && $auditDevice?->photo_url) {
                    $images = [$auditDevice->photo_url];
                }

                AmcProduct::create([
                    'amc_id'        => $amc->id,
                    'name'          => $product->name ?: ($auditDevice?->model ?: 'Device'),
                    'type'          => $auditDevice?->device_type ?? $product->device_type ?? $product->type,
                    'model_no'      => $auditDevice?->model ?? $product->model_no,
                    'mac_address'   => $auditDevice?->serial_number ?? $product->serial_number,
                    'sku'           => $product->sku,
                    'hsn'           => $product->hsn,
                    'purchase_date' => ($auditDevice?->purchase_date ?? $product->purchase_date)?->format('Y-m-d'),
                    'brand'         => $auditDevice?->brand ?? $product->brand,
                    'images'        => $images,
                    'description'   => $descParts ? Str::limit(implode(' | ', $descParts), 250) : null,
                    'status'        => 'active',
                ]);
            }
        }

        return $amc;
    }

    public function ensureBarcodesForQuotation(Quotation $quotation): void
    {
        $quotation->loadMissing('products.auditDevice');

        foreach ($quotation->products as $product) {
            if ($product->barcode_value && $product->barcode_image_url && file_exists(public_path($product->barcode_image_url))) {
                continue;
            }

            $barcodeValue = $product->barcode_value;
            if (! $barcodeValue) {
                $serial = $product->serial_number ?: $product->auditDevice?->serial_number;
                $base = $serial
                    ? strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $serial))
                    : 'AMC-' . strtoupper(Str::random(10));

                $barcodeValue = $base ?: ('AMC-' . strtoupper(Str::random(10)));
                if (QuotationProduct::where('barcode_value', $barcodeValue)->where('id', '!=', $product->id)->exists()) {
                    $barcodeValue = $barcodeValue . '-' . $product->id;
                }
            }

            $barcodeImagePath = $this->generateBarcodeImage($barcodeValue);

            $product->update([
                'barcode_value'     => $barcodeValue,
                'barcode_image_url' => $barcodeImagePath,
                'barcode_type'      => 'CODE128',
            ]);
        }
    }

    public function lookupByBarcode(string $code): ?array
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $relations = [
            'auditDevice.auditAssignment.fieldExecutive',
            'auditDevice.auditAssignment.assignedBy',
            'quotation.auditAssignment.fieldExecutive',
            'quotation.leadDetails.customer',
            'quotation.leadDetails.customerAddress',
            'quotation.amcDetail.amcPlan',
        ];

        $product = QuotationProduct::with($relations)
            ->where('barcode_value', $trimmed)
            ->first();

        if (! $product) {
            $product = QuotationProduct::with($relations)
                ->where('serial_number', $trimmed)
                ->latest('id')
                ->first();
        }

        if (! $product) {
            return null;
        }

        $auditDevice = $product->auditDevice;
        $quotation   = $product->quotation;
        $audit       = $auditDevice?->auditAssignment ?? $quotation?->auditAssignment;
        $lead        = $quotation?->leadDetails;
        $customer    = $lead?->customer;
        $address     = $lead?->customerAddress;
        $amcDetail   = $quotation?->amcDetail?->first();

        return [
            'product_id'           => $product->id,
            'audit_device_id'      => $product->audit_device_id,
            'barcode_value'        => $product->barcode_value,
            'barcode_image_url'    => $product->barcode_image_url ? asset($product->barcode_image_url) : null,
            'barcode_type'         => $product->barcode_type,

            // Product + Audit device details
            'product_name'         => $product->name,
            'brand'                => $auditDevice?->brand ?? $product->brand,
            'model'                => $auditDevice?->model ?? $product->model_no,
            'device_type'          => $auditDevice?->device_type ?? ($product->device_type ?? $product->type),
            'serial_number'        => $auditDevice?->serial_number ?? $product->serial_number,
            'os_version'           => $auditDevice?->os_version ?? $product->os_version,
            'physical_condition'   => $auditDevice?->physical_condition,
            'installed_software'   => $auditDevice?->installed_software,
            'purchase_date'        => ($auditDevice?->purchase_date ?? $product->purchase_date)?->format('Y-m-d'),
            'existing_issues'      => $auditDevice?->existing_issues ?? $product->existing_issues,
            'amc_suggested_price'  => $auditDevice?->amc_suggested_price,
            'photo_url'            => $auditDevice?->photo_url ? asset($auditDevice->photo_url) : null,
            'sku'                  => $product->sku,
            'hsn'                  => $product->hsn,
            'quantity'             => $product->quantity,
            'unit_price'           => $product->unit_price,
            'tax_rate'             => $product->tax_rate,
            'line_total'           => $product->line_total,
            'description'          => $product->description,

            // Manufacturer warranty details (from audit device / quotation product)
            'warranty_status'      => $auditDevice?->warranty_status ?? $product->warranty_status,
            'warranty_type'        => $auditDevice?->warranty_type ?? $product->warranty_type,
            'warranty_start_date'  => ($auditDevice?->warranty_start_date ?? $product->warranty_start_date)?->format('Y-m-d'),
            'warranty_expiry_date' => ($auditDevice?->warranty_expiry_date ?? $product->warranty_expiry_date)?->format('Y-m-d'),
            'warranty_provider'    => $auditDevice?->warranty_provider ?? $product->warranty_provider,
            'warranty_ref_number'  => $auditDevice?->warranty_ref_number ?? $product->warranty_ref_number,

            // Audit info
            'audit_id'             => $audit?->id,
            'audit_status'         => $audit?->status,
            'audit_scheduled_date' => $audit?->scheduled_date?->format('Y-m-d'),
            'audit_submitted_at'   => $audit?->submitted_at?->format('Y-m-d H:i:s'),
            'audit_location'       => $audit?->location,
            'audit_notes'          => $audit?->notes,
            'field_executive'      => $audit?->fieldExecutive
                ? trim(($audit->fieldExecutive->first_name ?? '') . ' ' . ($audit->fieldExecutive->last_name ?? ''))
                : null,

            // Quotation & AMC info
            'quotation_id'         => $quotation?->id,
            'quotation_number'     => $quotation?->quote_number,
            'quotation_status'     => $quotation?->status,
            'accepted_at'          => $quotation?->accepted_at,
            'amc_category'         => $product->amc_category,
            'amc_status'           => $amcDetail ? 'active' : null,
            'amc_plan_name'        => $amcDetail?->amcPlan?->plan_name,
            'amc_plan_duration'    => $amcDetail?->plan_duration,
            'amc_start_date'       => $amcDetail?->plan_start_date,
            'amc_valid_till'       => $amcDetail?->plan_end_date,
            'amc_priority'         => $amcDetail?->priority_level,

            // Customer info
            'lead_number'          => $lead?->lead_number,
            'customer_name'        => $customer ? trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) : null,
            'customer_contact'     => $customer?->phone,
            'customer_email'       => $customer?->email,
            'customer_address'     => $address
                ? trim(implode(', ', array_filter([$address->branch_name, $address->address1, $address->address2, $address->city, $address->state, $address->pincode])))
                : null,
        ];
    }

    public function rejectByCustomer(Quotation $quotation, ?Customer $customer = null, ?string $reason = null): Quotation
    {
        DB::transaction(function () use ($quotation, $customer, $reason) {
            $quotation->loadMissing('leadDetails.customer', 'leadDetails.staff');

            $cleanReason = filled($reason) ? trim($reason) : null;
            $updatedNotes = $cleanReason
                ? trim(($quotation->notes ? $quotation->notes . ' | ' : '') . 'Rejected: ' . $cleanReason)
                : $quotation->notes;

            $quotation->update([
                'status' => 'rejected',
                'notes'  => $updatedNotes,
            ]);

            if ($cleanReason) {
                $this->createMessageRecord(
                    $quotation,
                    'customer',
                    $customer?->id ?? $quotation->leadDetails?->customer_id,
                    $this->formatCustomerName($customer ?? $quotation->leadDetails?->customer),
                    'Rejected Reason: ' . $cleanReason
                );
            }
        });

        $this->notifyStaff(
            $quotation,
            'Quotation Rejected',
            "Customer rejected quotation {$quotation->quote_number}.",
            'quotation_rejected'
        );

        return $quotation->fresh(['products', 'messages']);
    }

    public function addMessage(
        Quotation $quotation,
        string $senderType,
        ?int $senderId,
        ?string $senderName,
        string $message
    ): QuotationMessage {
        $quotation->loadMissing('leadDetails.customer', 'leadDetails.staff');

        $record = $this->createMessageRecord($quotation, $senderType, $senderId, $senderName, trim($message));

        if ($senderType === 'customer') {
            $this->notifyStaff(
                $quotation,
                'New Quotation Message',
                "{$record->sender_name} sent a message on quotation {$quotation->quote_number}.",
                'quotation_message'
            );
        } elseif ($customer = $quotation->leadDetails?->customer) {
            $this->notifyCustomer(
                $customer,
                'Quotation Message',
                "Update on quotation {$quotation->quote_number}: " . Str::limit($record->message, 120),
                [
                    'category'     => 'quotation',
                    'type'         => 'quotation_message',
                    'quotation_id' => (string) $quotation->id,
                    'quote_number' => (string) $quotation->quote_number,
                    'url'          => route('my-account-quotations.view', $quotation->id),
                ]
            );
        }

        return $record;
    }

    private function createMessageRecord(
        Quotation $quotation,
        string $senderType,
        ?int $senderId,
        ?string $senderName,
        string $message
    ): QuotationMessage {
        return QuotationMessage::create([
            'quotation_id' => $quotation->id,
            'sender_type'  => $senderType,
            'sender_id'    => $senderId,
            'sender_name'  => $senderName ?: ($senderType === 'customer' ? 'Customer' : 'CRM Staff'),
            'message'      => $message,
        ]);
    }

    private function formatCustomerName(?Customer $customer): string
    {
        if (! $customer) {
            return 'Customer';
        }

        return trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: 'Customer';
    }

    private function notifyCustomer(Customer $customer, string $title, string $body, array $data): void
    {
        try {
            $customer->notify(new CrmActivityNotification([
                'title'      => $title,
                'message'    => $body,
                'category'   => $data['category'] ?? 'quotation',
                'route_name' => $data['type'] ?? 'quotation',
                'url'        => $data['url'] ?? null,
                'created_at' => now()->toIso8601String(),
            ]));

            SendFcmNotification::dispatch([], $title, $body, $data, [$customer->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function notifyStaff(Quotation $quotation, string $title, string $body, string $type): void
    {
        try {
            $staffIds = collect([$quotation->staff_id, $quotation->leadDetails?->staff_id])
                ->filter()
                ->unique()
                ->values();

            $recipients = $staffIds->isNotEmpty()
                ? Staff::whereIn('id', $staffIds)->get()
                : Staff::query()->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted'])->get();

            if ($recipients->isEmpty()) {
                return;
            }

            $url = route('quotation.view', $quotation->id);
            $payload = [
                'title'      => $title,
                'message'    => $body,
                'category'   => 'quotation',
                'route_name' => $type,
                'url'        => $url,
                'created_at' => now()->toIso8601String(),
            ];

            $recipients->each(fn (Staff $staff) => $staff->notify(new CrmActivityNotification($payload)));

            SendFcmNotification::dispatch(
                $recipients->pluck('id')->all(),
                $title,
                $body,
                [
                    'category'     => 'quotation',
                    'type'         => $type,
                    'quotation_id' => (string) $quotation->id,
                    'url'          => $url,
                ]
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function generateBarcodeImage(string $value): string
    {
        $dir = public_path('uploads/barcodes');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $safeValue = preg_replace('/[^A-Za-z0-9\-_]/', '', $value);
        $filename  = 'barcode_' . $safeValue . '.png';
        $path      = $dir . '/' . $filename;

        if (! file_exists($path)) {
            try {
                $dns1d     = new DNS1D();
                $pngBase64 = $dns1d->getBarcodePNG($value, 'C128');
                file_put_contents($path, base64_decode($pngBase64));
            } catch (\Exception $e) {
                return '';
            }
        }

        return 'uploads/barcodes/' . $filename;
    }

    public function buildQuotationPdf(Quotation $quotation)
    {
        $quotation->loadMissing([
            'leadDetails.customer',
            'leadDetails.customerAddress',
            'products',
            'amcDetail.amcPlan',
        ]);

        return Pdf::loadView('crm.quotation.quotation_pdf', [
            'quotation' => $quotation,
        ])->setPaper('a4', 'portrait');
    }

    public function generateQuotationPdf(Quotation $quotation): string
    {
        $dir = public_path('uploads/quotations');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $safeQuote = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) ($quotation->quote_number ?: $quotation->id));
        $relativePath = 'uploads/quotations/quotation_' . $quotation->id . '_' . $safeQuote . '.pdf';

        $pdf = $this->buildQuotationPdf($quotation);
        file_put_contents(public_path($relativePath), $pdf->output());

        if ($quotation->quote_document_path !== $relativePath) {
            $quotation->update(['quote_document_path' => $relativePath]);
        }

        return $relativePath;
    }

    public function downloadQuotationPdf(Quotation $quotation)
    {
        $this->generateQuotationPdf($quotation);

        $safeQuote = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) ($quotation->quote_number ?: $quotation->id));
        $filename = 'Quotation-' . $safeQuote . '.pdf';

        return response()->download(public_path($quotation->quote_document_path), $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function downloadBarcodesPdf(Quotation $quotation)
    {
        $this->ensureBarcodesForQuotation($quotation);
        $quotation->load(['leadDetails.customer', 'products']);

        $safeQuote = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) ($quotation->quote_number ?: $quotation->id));
        $pdf = Pdf::loadView('crm.quotation.barcodes_pdf', [
            'quotation' => $quotation,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('Barcodes-' . $safeQuote . '.pdf');
    }

    public function downloadBarcodesWord(Quotation $quotation)
    {
        $this->ensureBarcodesForQuotation($quotation);
        $quotation->load(['leadDetails.customer', 'products']);

        $customer = $quotation->leadDetails?->customer;
        $customerName = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: 'N/A';
        $barcodeProducts = $quotation->products->filter(fn ($p) => ! empty($p->barcode_value))->values();

        $boundary = '----=_NextPart_' . Str::random(16);
        $imageParts = [];
        $cellsHtml = '';

        foreach ($barcodeProducts->chunk(3) as $row) {
            $cellsHtml .= '<tr>';
            foreach ($row as $idx => $product) {
                $cid = 'barcode_' . $product->id;
                $imgHtml = '';
                $imgPath = $product->barcode_image_url ? public_path($product->barcode_image_url) : null;
                if ($imgPath && file_exists($imgPath)) {
                    $imageParts[] = [
                        'cid'  => $cid,
                        'name' => 'barcode_' . $product->id . '.png',
                        'data' => chunk_split(base64_encode(file_get_contents($imgPath))),
                    ];
                    $imgHtml = '<div style="margin:6pt 0;"><img src="cid:' . $cid . '" width="175" height="36" style="width:175px;height:36px;" alt="' . e($product->barcode_value) . '"></div>';
                }

                $brandModel = e(trim(($product->brand ?? '') . ' ' . ($product->model_no ?? '')));
                $serialLine = $product->serial_number ? '<br>SN: ' . e($product->serial_number) : '';
                $typeLabel = e($product->device_type ?? ($product->type ?? 'Device'));

                $cellsHtml .= '<td width="33%" style="width:170pt;border:1pt solid #333333;padding:6pt;text-align:center;vertical-align:top;word-wrap:break-word;">'
                    . '<div style="font-size:8.5pt;color:#666666;">' . e($quotation->quote_number) . ' &bull; ' . $typeLabel . '</div>'
                    . '<div style="font-size:10pt;font-weight:bold;margin:3pt 0;">' . e($product->name) . '</div>'
                    . '<div style="font-size:8.5pt;color:#555555;">' . $brandModel . $serialLine . '</div>'
                    . $imgHtml
                    . '<div style="font-family:Consolas,monospace;font-size:9.5pt;font-weight:bold;">' . e($product->barcode_value) . '</div>'
                    . '</td>';
            }
            for ($pad = $row->count(); $pad < 3; $pad++) {
                $cellsHtml .= '<td width="33%" style="width:170pt;border:none;"></td>';
            }
            $cellsHtml .= '</tr>';
        }

        if ($cellsHtml === '') {
            $cellsHtml = '<tr><td colspan="3" style="text-align:center;padding:16pt;color:#666666;">No generated barcodes found for this quotation.</td></tr>';
        }

        $htmlDoc = '<!DOCTYPE html>'
            . '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">'
            . '<head><meta charset="utf-8"><title>Barcodes ' . e($quotation->quote_number) . '</title>'
            . '<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom><w:DoNotOptimizeForBrowser/></w:WordDocument></xml><![endif]-->'
            . '<style>'
            . '@page WordSection1 { size: 595.3pt 841.9pt; mso-page-orientation: portrait; margin: 36pt 36pt 36pt 36pt; mso-header-margin: 24pt; mso-footer-margin: 24pt; mso-paper-source: 0; }'
            . 'div.WordSection1 { page: WordSection1; }'
            . 'body { font-family: Arial, sans-serif; font-size: 10pt; color: #1f2937; margin: 0; }'
            . 'table.labels { width: 523pt; table-layout: fixed; border-collapse: separate; border-spacing: 6pt; }'
            . '</style>'
            . '</head>'
            . '<body><div class="WordSection1">'
            . '<h3 style="margin:0 0 3pt 0;font-size:13pt;">SRB Computers — Device Barcode Labels</h3>'
            . '<p style="margin:0 0 8pt 0;font-size:9.5pt;color:#555555;">Quotation: <strong>' . e($quotation->quote_number) . '</strong> | Client: <strong>' . e($customerName) . '</strong> | Total Labels: ' . $barcodeProducts->count() . '</p>'
            . '<table class="labels" width="697" cellpadding="5" cellspacing="6">'
            . $cellsHtml
            . '</table></div></body></html>';

        // MHTML (.doc) embeds PNG barcode images directly as MIME parts so Word displays them offline
        $mhtml  = "MIME-Version: 1.0\r\n";
        $mhtml .= "Content-Type: multipart/related; boundary=\"{$boundary}\"\r\n\r\n";
        $mhtml .= "--{$boundary}\r\n";
        $mhtml .= "Content-Type: text/html; charset=\"utf-8\"\r\n";
        $mhtml .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
        $mhtml .= quoted_printable_encode($htmlDoc) . "\r\n\r\n";

        foreach ($imageParts as $part) {
            $mhtml .= "--{$boundary}\r\n";
            $mhtml .= "Content-Type: image/png; name=\"{$part['name']}\"\r\n";
            $mhtml .= "Content-Transfer-Encoding: base64\r\n";
            $mhtml .= "Content-ID: <{$part['cid']}>\r\n";
            $mhtml .= "Content-Location: {$part['name']}\r\n\r\n";
            $mhtml .= $part['data'] . "\r\n";
        }

        $mhtml .= "--{$boundary}--";

        $safeQuote = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) ($quotation->quote_number ?: $quotation->id));

        return response($mhtml, 200, [
            'Content-Type'        => 'application/msword',
            'Content-Disposition' => 'attachment; filename="Barcodes-' . $safeQuote . '.doc"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }
}
