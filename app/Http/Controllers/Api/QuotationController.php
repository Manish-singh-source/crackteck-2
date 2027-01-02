<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuotationResource;
use App\Models\AmcPlan;
use App\Models\AuditAssignment;
use App\Models\AuditDevice;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\QuotationAmcDetail;
use App\Models\QuotationProduct;
use App\Models\Staff;
use App\Services\QuotationWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class QuotationController extends Controller
{
    private function isManagerOrAdmin(?Staff $staff): bool
    {
        if (! $staff) {
            return false;
        }
        $role = strtolower(str_replace([' ', '-'], '_', trim((string) $staff->staff_role)));

        return in_array($role, ['admin', 'super_admin', 'manager', 'crm_manager', 'operation_manager', 'operations_manager'], true);
    }

    private function findAccessibleQuotation($userId, $quotationId, array $relations = []): ?Quotation
    {
        $staff = Staff::find($userId);
        $query = Quotation::with($relations)->where('id', $quotationId);

        if (! $this->isManagerOrAdmin($staff)) {
            $query->where(function ($q) use ($userId) {
                $q->where('staff_id', $userId)
                    ->orWhereHas('leadDetails', fn ($lq) => $lq->where('staff_id', $userId));
            });
        }

        return $query->first();
    }

    private function generateQuoteNumber(): string
    {
        // Quotations get their own series: "SRV-" is the service-request number format,
        // so sharing it produced e.g. quotation SRV-2026-0001 next to service request SRV-2026-0001.
        $prefix = 'QT-'.date('Y').'-';
        $last = Quotation::where('quote_number', 'like', $prefix.'%')
            ->orderByRaw('CAST(SUBSTRING(quote_number, ?) AS UNSIGNED) DESC', [strlen($prefix) + 1])
            ->value('quote_number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function syncProductsAndRecalculate(Quotation $quotation, array $products, ?Request $request = null): void
    {
        $subtotal = 0;
        $discount = 0;
        $taxAmount = 0;
        $total = 0;

        foreach ($products as $index => $productData) {
            $path = null;
            if (isset($productData['images']) && $productData['images'] instanceof \Illuminate\Http\UploadedFile) {
                $file = $productData['images'];
                $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/quotation/products'), $filename);
                $path = 'uploads/crm/quotation/products/' . $filename;
            }

            $qty = max(1, (int) ($productData['quantity'] ?? 1));
            $unitPrice = (float) ($productData['unit_price'] ?? 0);
            $discountPerUnit = (float) ($productData['discount_per_unit'] ?? 0);
            $taxRate = (float) ($productData['tax_rate'] ?? 0);

            $lineSubtotal = max(0, ($unitPrice - $discountPerUnit) * $qty);
            $lineTax = ($lineSubtotal * $taxRate) / 100;
            $computedLineTotal = $lineSubtotal + $lineTax;
            $lineTotal = isset($productData['line_total']) && $productData['line_total'] !== '' && $productData['line_total'] !== null
                ? (float) $productData['line_total']
                : $computedLineTotal;

            $attributes = [
                'quotation_id'         => $quotation->id,
                'audit_device_id'      => ! empty($productData['audit_device_id']) ? (int) $productData['audit_device_id'] : null,
                'name'                 => $productData['name'],
                'type'                 => $productData['type'] ?? ($productData['device_type'] ?? null),
                'device_type'          => $productData['device_type'] ?? ($productData['type'] ?? null),
                'model_no'             => $productData['model_no'] ?? null,
                'hsn'                  => $productData['hsn'] ?? null,
                'sku'                  => $productData['sku'] ?? null,
                'purchase_date'        => ! empty($productData['purchase_date']) ? $productData['purchase_date'] : null,
                'brand'                => $productData['brand'] ?? null,
                'description'          => $productData['description'] ?? null,
                'quantity'             => $qty,
                'unit_price'           => $unitPrice,
                'discount_per_unit'    => $discountPerUnit,
                'tax_rate'             => $taxRate,
                'line_total'           => $lineTotal,
                'sort_order'           => $index,
                'serial_number'        => $productData['serial_number'] ?? null,
                'os_version'           => $productData['os_version'] ?? null,
                'existing_issues'      => $productData['existing_issues'] ?? null,
                'amc_category'         => $productData['amc_category'] ?? null,
                'warranty_status'      => $productData['warranty_status'] ?? null,
                'warranty_type'        => $productData['warranty_type'] ?? null,
                'warranty_start_date'  => ! empty($productData['warranty_start_date']) ? $productData['warranty_start_date'] : null,
                'warranty_expiry_date' => ! empty($productData['warranty_expiry_date']) ? $productData['warranty_expiry_date'] : null,
                'warranty_provider'    => $productData['warranty_provider'] ?? null,
                'warranty_ref_number'  => $productData['warranty_ref_number'] ?? null,
            ];

            if ($path) {
                $attributes['images'] = $path;
            }

            if (! empty($productData['id']) && ($existing = QuotationProduct::where('quotation_id', $quotation->id)->find($productData['id']))) {
                $existing->update($attributes);
            } else {
                QuotationProduct::create($attributes);
            }

            $subtotal += $unitPrice * $qty;
            $discount += $discountPerUnit * $qty;
            $taxAmount += $lineTax;
            $total += $lineTotal;
        }

        if ($request && empty($products)) {
            $subtotal = (float) ($request->subtotal ?? $quotation->subtotal ?? 0);
            $discount = (float) ($request->discount_amount ?? $quotation->discount_amount ?? 0);
            $taxAmount = (float) ($request->tax_amount ?? $quotation->tax_amount ?? 0);
            $total = max(0, $subtotal - $discount + $taxAmount);
        } elseif ($request && $request->filled('discount_amount') && $discount == 0.0) {
            $discount = (float) $request->discount_amount;
            $taxAmount = $request->filled('tax_amount') ? (float) $request->tax_amount : $taxAmount;
            $total = max(0, $subtotal - $discount + $taxAmount);
        } elseif ($request && $request->filled('tax_amount') && $taxAmount == 0.0) {
            $taxAmount = (float) $request->tax_amount;
            $total = max(0, $subtotal - $discount + $taxAmount);
        }

        $quotation->update([
            'total_items'     => $quotation->products()->count(),
            'subtotal'        => $subtotal,
            'discount_amount' => $discount,
            'tax_amount'      => $taxAmount,
            'total_amount'    => $total,
        ]);
    }

    private function recalculateTotalsFromProducts(Quotation $quotation): void
    {
        $products = $quotation->products()->get();
        $subtotal = 0;
        $discount = 0;
        $taxAmount = 0;
        $total = 0;

        foreach ($products as $p) {
            $qty = max(1, (int) ($p->quantity ?? 1));
            $unitPrice = (float) ($p->unit_price ?? 0);
            $discUnit = (float) ($p->discount_per_unit ?? 0);
            $taxRate = (float) ($p->tax_rate ?? 0);
            $lineSub = max(0, ($unitPrice - $discUnit) * $qty);
            $lineTax = ($lineSub * $taxRate) / 100;

            $subtotal += $unitPrice * $qty;
            $discount += $discUnit * $qty;
            $taxAmount += $lineTax;
            $total += (float) ($p->line_total ?? ($lineSub + $lineTax));
        }

        $quotation->update([
            'total_items'     => $products->count(),
            'subtotal'        => $subtotal,
            'discount_amount' => $discount,
            'tax_amount'      => $taxAmount,
            'total_amount'    => $total,
        ]);

        if ($amcDetail = $quotation->amcDetail()->first()) {
            $amcDetail->update(['total_amount' => $total]);
        }
    }

    private function syncAmcDetailFromRequest(Quotation $quotation, Request $request): void
    {
        if (! $request->filled('amc_plan_id')) {
            return;
        }

        $amcPlan = AmcPlan::find($request->amc_plan_id);
        $duration = (int) ($request->input('plan_duration') ?: ($amcPlan->duration ?? 12));
        $startDate = Carbon::parse($request->input('plan_start_date') ?: now()->toDateString());
        $endDate = $startDate->copy()->addMonths($duration);
        $explicitAmount = $request->input('amc_total_amount', $request->input('total_amount'));
        $totalAmount = ($explicitAmount !== null && $explicitAmount !== '' && (float) $explicitAmount > 0)
            ? (float) $explicitAmount
            : ((float) ($quotation->total_amount ?? 0) > 0 ? (float) $quotation->total_amount : (float) ($amcPlan->total_cost ?? 0));

        $quotation->amcDetail()->updateOrCreate(
            ['quotation_id' => $quotation->id],
            [
                'amc_plan_id'      => $request->amc_plan_id,
                'plan_duration'    => $duration,
                'total_amount'     => $totalAmount,
                'plan_start_date'  => $startDate->toDateString(),
                'plan_end_date'    => $endDate->toDateString(),
                'priority_level'   => $request->input('priority_level') ?: 'Medium',
                'additional_notes' => $request->input('additional_notes'),
            ]
        );
    }

    public function index(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'user_id' => 'required',
            'lead_id' => 'nullable|integer|exists:leads,id',
            'status'  => 'nullable|in:draft,sent,accepted,rejected,converted',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $userId = $validated->validated()['user_id'];
        $staff = Staff::find($userId);

        $query = Quotation::with('leadDetails.customer', 'products', 'amcDetail.amcPlan')
            ->withCount('messages')
            ->orderByDesc('created_at');

        if (! $this->isManagerOrAdmin($staff)) {
            $query->where(function ($q) use ($userId) {
                $q->where('staff_id', $userId)
                    ->orWhereHas('leadDetails', fn ($lq) => $lq->where('staff_id', $userId));
            });
        }

        if ($request->filled('lead_id')) {
            $query->where('lead_id', $request->integer('lead_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $quotations = $query->get();

        return response()->json(['success' => true, 'message' => 'Quotations found successfully.', 'data' => $quotations]);
    }

    public function store(Request $request, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'user_id'                         => 'required',
            'lead_id'                         => 'required|exists:leads,id',
            'quote_date'                      => 'required|date',
            'expiry_date'                     => 'required|date',
            'subtotal'                        => 'nullable|numeric',
            'discount_amount'                 => 'nullable|numeric',
            'tax_amount'                      => 'nullable|numeric',
            'total_amount'                    => 'nullable|numeric',
            'amc_total_amount'                => 'nullable|numeric',
            'terms_conditions'                => 'nullable|string',
            'notes'                           => 'nullable|string',
            'audit_assignment_id'             => 'nullable|integer|exists:audit_assignments,id',
            'products'                        => 'nullable|array',
            'products.*.name'                 => 'required_with:products|string',
            'products.*.type'                 => 'nullable|string',
            'products.*.device_type'          => 'nullable|string',
            'products.*.model_no'             => 'nullable|string',
            'products.*.hsn'                  => 'nullable|string',
            'products.*.sku'                  => 'nullable|string',
            'products.*.purchase_date'        => 'nullable|string',
            'products.*.brand'                => 'nullable|string',
            'products.*.description'          => 'nullable|string',
            'products.*.quantity'             => 'nullable|integer|min:1',
            'products.*.unit_price'           => 'nullable|numeric|min:0',
            'products.*.discount_per_unit'    => 'nullable|numeric|min:0',
            'products.*.tax_rate'             => 'nullable|numeric|min:0',
            'products.*.line_total'           => 'nullable|numeric|min:0',
            'products.*.serial_number'        => 'nullable|string',
            'products.*.os_version'           => 'nullable|string',
            'products.*.warranty_status'      => 'nullable|string',
            'products.*.warranty_type'        => 'nullable|string',
            'products.*.warranty_start_date'  => 'nullable|date',
            'products.*.warranty_expiry_date' => 'nullable|date',
            'products.*.warranty_provider'    => 'nullable|string',
            'products.*.warranty_ref_number'  => 'nullable|string',
            'products.*.existing_issues'      => 'nullable|string',
            'products.*.amc_category'         => 'nullable|string',
            'products.*.audit_device_id'      => 'nullable|integer',
            'amc_plan_id'                     => 'nullable|exists:amc_plans,id',
            'plan_duration'                   => 'nullable|integer|min:0',
            'plan_start_date'                 => 'nullable|date',
            'priority_level'                  => 'nullable|string',
            'additional_notes'                => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        try {
            DB::beginTransaction();

            $quoteNo = $request->input('quote_number') ?: $this->generateQuoteNumber();
            $quotation = Quotation::create([
                'staff_id'             => $request->user_id,
                'lead_id'              => $request->lead_id,
                'audit_assignment_id'  => $request->audit_assignment_id,
                'quote_id'             => $quoteNo,
                'quote_number'         => $quoteNo,
                'quote_date'           => $request->quote_date,
                'expiry_date'          => $request->expiry_date,
                'currency'             => 'INR',
                'subtotal'             => 0,
                'discount_amount'      => $request->discount_amount ?? 0,
                'tax_amount'           => $request->tax_amount ?? 0,
                'total_amount'         => 0,
                'terms_conditions'     => $request->terms_conditions,
                'notes'                => $request->notes,
                'status'               => 'draft',
            ]);

            $this->syncProductsAndRecalculate($quotation, $request->input('products', []), $request);
            $this->syncAmcDetailFromRequest($quotation, $request);

            DB::commit();

            try {
                $workflow->generateQuotationPdf($quotation);
            } catch (\Throwable $e) {
                report($e);
            }

            $quotation->load('products', 'amcDetail.amcPlan', 'leadDetails.customer');

            return response()->json([
                'success' => true,
                'message' => 'Quotation created successfully.',
                'pdf_url' => $quotation->quote_document_path ? asset($quotation->quote_document_path) : null,
                'data'    => $quotation,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Failed to create quotation.', 'error' => $e->getMessage()], 500);
        }
    }

    public function show(Request $request, $quote_id, QuotationWorkflowService $workflow)
    {
        $validated = Validator::make($request->all(), [
            'user_id' => 'required',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $quotation = $this->findAccessibleQuotation(
            $validated->validated()['user_id'],
            $quote_id,
            ['leadDetails.customer', 'leadDetails.customerAddress', 'auditAssignment', 'products.auditDevice', 'amcDetail.amcPlan', 'messages']
        );

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        if (! $quotation->quote_document_path || ! file_exists(public_path($quotation->quote_document_path))) {
            $workflow->generateQuotationPdf($quotation);
            $quotation->refresh();
        }

        return response()->json([
            'success' => true,
            'message' => 'Quotation found successfully.',
            'pdf_url' => $quotation->quote_document_path ? asset($quotation->quote_document_path) : null,
            'data'    => $quotation,
        ]);
    }

    public function update(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'user_id'                         => 'required',
            'lead_id'                         => 'nullable|exists:leads,id',
            'audit_assignment_id'             => 'nullable|integer|exists:audit_assignments,id',
            'quote_date'                      => 'nullable|date',
            'expiry_date'                     => 'nullable|date',
            'discount_amount'                 => 'nullable|numeric',
            'tax_amount'                      => 'nullable|numeric',
            'amc_total_amount'                => 'nullable|numeric',
            'terms_conditions'                => 'nullable|string',
            'notes'                           => 'nullable|string',
            'amc_plan_id'                     => 'nullable|exists:amc_plans,id',
            'plan_duration'                   => 'nullable|integer|min:0',
            'plan_start_date'                 => 'nullable|date',
            'priority_level'                  => 'nullable|string',
            'additional_notes'                => 'nullable|string',
            'products'                        => 'nullable|array',
            'products.*.name'                 => 'required_with:products|string',
            'products.*.unit_price'           => 'nullable|numeric|min:0',
            'products.*.discount_per_unit'    => 'nullable|numeric|min:0',
            'products.*.tax_rate'             => 'nullable|numeric|min:0',
            'products.*.line_total'           => 'nullable|numeric|min:0',
            'products.*.quantity'             => 'nullable|integer|min:1',
            'products.*.hsn'                  => 'nullable|string',
            'products.*.sku'                  => 'nullable|string',
            'products.*.model_no'             => 'nullable|string',
            'products.*.brand'                => 'nullable|string',
            'products.*.type'                 => 'nullable|string',
            'products.*.device_type'          => 'nullable|string',
            'products.*.serial_number'        => 'nullable|string',
            'products.*.os_version'           => 'nullable|string',
            'products.*.existing_issues'      => 'nullable|string',
            'products.*.warranty_status'      => 'nullable|string',
            'products.*.warranty_type'        => 'nullable|string',
            'products.*.warranty_start_date'  => 'nullable|date',
            'products.*.warranty_expiry_date' => 'nullable|date',
            'products.*.warranty_provider'    => 'nullable|string',
            'products.*.warranty_ref_number'  => 'nullable|string',
            'products.*.amc_category'         => 'nullable|string',
            'products.*.audit_device_id'      => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $quotation = $this->findAccessibleQuotation($request->user_id, $quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        DB::transaction(function () use ($quotation, $request) {
            $quotation->update($request->only([
                'lead_id', 'audit_assignment_id', 'quote_date', 'expiry_date',
                'discount_amount', 'tax_amount', 'terms_conditions', 'notes',
            ]));

            if ($request->has('products') && is_array($request->products)) {
                $keepIds = collect($request->products)->pluck('id')->filter()->all();
                $quotation->products()->when(! empty($keepIds), fn ($q) => $q->whereNotIn('id', $keepIds))->delete();
                $this->syncProductsAndRecalculate($quotation, $request->products, $request);
            }

            $this->syncAmcDetailFromRequest($quotation, $request);
        });

        try {
            $workflow->generateQuotationPdf($quotation->fresh());
        } catch (\Throwable $e) {
            report($e);
        }

        $quotation->load('products', 'amcDetail.amcPlan', 'leadDetails.customer');

        return response()->json([
            'success' => true,
            'message' => 'Quotation updated successfully.',
            'pdf_url' => $quotation->quote_document_path ? asset($quotation->quote_document_path) : null,
            'data'    => $quotation,
        ]);
    }

    public function destroy(Request $request, $quotation_id)
    {
        $validated = Validator::make($request->all(), [
            'user_id' => 'required',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $quotation = $this->findAccessibleQuotation($validated->validated()['user_id'], $quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        $quotation->delete();

        return response()->json(['success' => true, 'message' => 'Quotation deleted successfully']);
    }

    /**
     * Create a quotation pre-filled from an audit assignment's devices (including warranty & optional AMC plan).
     */
    public function createFromAudit(Request $request, $audit_id, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'user_id'          => 'required',
            'quote_date'       => 'required|date',
            'expiry_date'      => 'required|date',
            'discount_amount'  => 'nullable|numeric',
            'tax_amount'       => 'nullable|numeric',
            'terms_conditions' => 'nullable|string',
            'notes'            => 'nullable|string',
            'amc_plan_id'      => 'nullable|exists:amc_plans,id',
            'plan_duration'    => 'nullable|integer|min:0',
            'plan_start_date'  => 'nullable|date',
            'priority_level'   => 'nullable|string',
            'additional_notes' => 'nullable|string',
            'amc_total_amount' => 'nullable|numeric',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $audit = AuditAssignment::with('devices', 'lead')->find($audit_id);

        if (! $audit) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        if ($audit->status !== 'completed') {
            return response()->json(['success' => false, 'message' => 'Audit is not yet completed'], 422);
        }

        try {
            DB::beginTransaction();

            $quoteNo = $this->generateQuoteNumber();
            $quotation = Quotation::create([
                'staff_id'            => $request->user_id,
                'lead_id'             => $audit->lead_id,
                'audit_assignment_id' => $audit->id,
                'quote_id'            => $quoteNo,
                'quote_number'        => $quoteNo,
                'quote_date'          => $request->quote_date,
                'expiry_date'         => $request->expiry_date,
                'currency'            => 'INR',
                'subtotal'            => 0,
                'discount_amount'     => $request->discount_amount ?? 0,
                'tax_amount'          => $request->tax_amount ?? 0,
                'total_amount'        => 0,
                'terms_conditions'    => $request->terms_conditions,
                'notes'               => $request->notes,
                'status'              => 'draft',
            ]);

            $mappedProducts = $audit->devices->map(function (AuditDevice $device) {
                $unitPrice = (float) ($device->amc_suggested_price ?? 0);

                return [
                    'audit_device_id'      => $device->id,
                    'name'                 => trim(($device->brand ?? '') . ' ' . ($device->model ?: $device->device_type)),
                    'type'                 => $device->device_type,
                    'device_type'          => $device->device_type,
                    'brand'                => $device->brand,
                    'model_no'             => $device->model,
                    'serial_number'        => $device->serial_number,
                    'os_version'           => $device->os_version,
                    'purchase_date'        => optional($device->purchase_date)->format('Y-m-d'),
                    'description'          => $device->installed_software ? ('Software: ' . $device->installed_software) : null,
                    'existing_issues'      => $device->existing_issues,
                    'warranty_status'      => $device->warranty_status,
                    'warranty_type'        => $device->warranty_type,
                    'warranty_start_date'  => optional($device->warranty_start_date)->format('Y-m-d'),
                    'warranty_expiry_date' => optional($device->warranty_expiry_date)->format('Y-m-d'),
                    'warranty_provider'    => $device->warranty_provider,
                    'warranty_ref_number'  => $device->warranty_ref_number,
                    'quantity'             => 1,
                    'unit_price'           => $unitPrice,
                    'discount_per_unit'    => 0,
                    'tax_rate'             => 0,
                    'line_total'           => $unitPrice,
                ];
            })->all();

            $this->syncProductsAndRecalculate($quotation, $mappedProducts, $request);
            $this->syncAmcDetailFromRequest($quotation, $request);

            DB::commit();

            try {
                $workflow->generateQuotationPdf($quotation);
            } catch (\Throwable $e) {
                report($e);
            }

            $quotation->load('products', 'amcDetail.amcPlan', 'leadDetails.customer');

            return response()->json([
                'success' => true,
                'message' => 'Quotation created from audit successfully.',
                'pdf_url' => $quotation->quote_document_path ? asset($quotation->quote_document_path) : null,
                'data'    => $quotation,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Failed to create quotation.', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Add a single product to an existing quotation (with optional dual-save to linked Audit).
     */
    public function addProduct(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'user_id'              => 'required',
            'name'                 => 'required|string',
            'type'                 => 'nullable|string',
            'device_type'          => 'nullable|in:PC,Laptop,Server,Printer,Other',
            'brand'                => 'nullable|string|max:100',
            'model_no'             => 'nullable|string|max:100',
            'serial_number'        => 'nullable|string|max:100',
            'os_version'           => 'nullable|string|max:100',
            'sku'                  => 'nullable|string|max:100',
            'hsn'                  => 'nullable|string|max:100',
            'purchase_date'        => 'nullable|date',
            'existing_issues'      => 'nullable|string',
            'description'          => 'nullable|string',
            'amc_category'         => 'nullable|string',
            'quantity'             => 'nullable|integer|min:1',
            'unit_price'           => 'nullable|numeric|min:0',
            'discount_per_unit'    => 'nullable|numeric|min:0',
            'tax_rate'             => 'nullable|numeric|min:0',
            'warranty_status'      => 'nullable|in:in_warranty,expired,unknown',
            'warranty_type'        => 'nullable|in:onsite,carry_in,mail_in,none',
            'warranty_start_date'  => 'nullable|date',
            'warranty_expiry_date' => 'nullable|date',
            'warranty_provider'    => 'nullable|string|max:100',
            'warranty_ref_number'  => 'nullable|string|max:100',
            'include_in_audit'     => 'nullable|boolean',
            'audit_assignment_id'  => 'nullable|integer|exists:audit_assignments,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $quotation = $this->findAccessibleQuotation($request->user_id, $quotation_id);
        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        $qty = max(1, (int) $request->input('quantity', 1));
        $unitPrice = (float) $request->input('unit_price', 0);
        $discountUnit = (float) $request->input('discount_per_unit', 0);
        $taxRate = (float) $request->input('tax_rate', 0);
        $lineSub = max(0, ($unitPrice - $discountUnit) * $qty);
        $lineTotal = $lineSub + (($lineSub * $taxRate) / 100);

        $result = DB::transaction(function () use ($quotation, $request, $qty, $unitPrice, $discountUnit, $taxRate, $lineTotal) {
            $auditDevice = null;
            $auditId = $request->input('audit_assignment_id') ?: $quotation->audit_assignment_id;

            if ($request->boolean('include_in_audit') && $auditId) {
                $auditDevice = AuditDevice::create([
                    'audit_assignment_id'  => $auditId,
                    'device_type'          => $request->input('device_type') ?: ($request->input('type') ?: 'Other'),
                    'brand'                => $request->input('brand'),
                    'model'                => $request->input('model_no') ?: $request->input('name'),
                    'serial_number'        => $request->input('serial_number'),
                    'os_version'           => $request->input('os_version'),
                    'purchase_date'        => $request->input('purchase_date'),
                    'existing_issues'      => $request->input('existing_issues'),
                    'physical_condition'   => 'good',
                    'installed_software'   => $request->input('description'),
                    'amc_suggested_price'  => $unitPrice,
                    'warranty_status'      => $request->input('warranty_status') ?: 'unknown',
                    'warranty_type'        => $request->input('warranty_type') ?: 'none',
                    'warranty_start_date'  => $request->input('warranty_start_date'),
                    'warranty_expiry_date' => $request->input('warranty_expiry_date'),
                    'warranty_provider'    => $request->input('warranty_provider'),
                    'warranty_ref_number'  => $request->input('warranty_ref_number'),
                ]);
            }

            $product = QuotationProduct::create([
                'quotation_id'         => $quotation->id,
                'audit_device_id'      => $auditDevice?->id,
                'name'                 => $request->input('name'),
                'type'                 => $request->input('type') ?: $request->input('device_type'),
                'device_type'          => $request->input('device_type') ?: $request->input('type'),
                'brand'                => $request->input('brand'),
                'model_no'             => $request->input('model_no'),
                'serial_number'        => $request->input('serial_number'),
                'os_version'           => $request->input('os_version'),
                'sku'                  => $request->input('sku'),
                'hsn'                  => $request->input('hsn'),
                'purchase_date'        => $request->input('purchase_date'),
                'existing_issues'      => $request->input('existing_issues'),
                'description'          => $request->input('description'),
                'amc_category'         => $request->input('amc_category'),
                'warranty_status'      => $request->input('warranty_status') ?: 'unknown',
                'warranty_type'        => $request->input('warranty_type') ?: 'none',
                'warranty_start_date'  => $request->input('warranty_start_date'),
                'warranty_expiry_date' => $request->input('warranty_expiry_date'),
                'warranty_provider'    => $request->input('warranty_provider'),
                'warranty_ref_number'  => $request->input('warranty_ref_number'),
                'quantity'             => $qty,
                'unit_price'           => $unitPrice,
                'discount_per_unit'    => $discountUnit,
                'tax_rate'             => $taxRate,
                'line_total'           => $lineTotal,
                'sort_order'           => $quotation->products()->count(),
            ]);

            $this->recalculateTotalsFromProducts($quotation);

            return ['product' => $product, 'audit_device' => $auditDevice];
        });

        try {
            $workflow->generateQuotationPdf($quotation->fresh());
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success'      => true,
            'message'      => $result['audit_device']
                ? 'Product added to quotation and audit successfully.'
                : 'Product added to quotation successfully.',
            'product'      => $result['product'],
            'audit_device' => $result['audit_device'],
            'quotation'    => $quotation->fresh(['products', 'amcDetail']),
        ], 201);
    }

    /**
     * Customer accepts the quotation — generates barcodes for each device.
     */
    public function accept(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required',
            'message'     => 'nullable|string|max:2000',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $quotation = Quotation::with('products', 'leadDetails')->find($quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        if ($quotation->leadDetails?->customer_id && (int) $quotation->leadDetails->customer_id !== (int) $request->customer_id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized quotation access'], 403);
        }

        if (! in_array($quotation->status, ['sent', 'draft'])) {
            return response()->json(['success' => false, 'message' => 'Quotation cannot be accepted in its current status'], 422);
        }

        try {
            $customer = Customer::find($request->customer_id);
            $updated = $workflow->acceptByCustomer($quotation, $customer, $request->input('message'));

            return response()->json(['success' => true, 'message' => 'Quotation accepted and barcodes generated.', 'data' => $updated]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to accept quotation.', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Customer rejects the quotation.
     */
    public function reject(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required',
            'reason'      => 'nullable|string|max:2000',
            'message'     => 'nullable|string|max:2000',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $quotation = Quotation::with('leadDetails')->find($quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        if ($quotation->leadDetails?->customer_id && (int) $quotation->leadDetails->customer_id !== (int) $request->customer_id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized quotation access'], 403);
        }

        $customer = Customer::find($request->customer_id);
        $updated = $workflow->rejectByCustomer($quotation, $customer, $request->input('reason') ?? $request->input('message'));

        return response()->json(['success' => true, 'message' => 'Quotation rejected successfully.', 'data' => $updated]);
    }

    /**
     * Send quotation to customer — changes status to 'sent' and pushes to customer website/app.
     */
    public function send(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $validated = Validator::make($request->all(), [
            'user_id' => 'required',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $quotation = $this->findAccessibleQuotation($request->user_id, $quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        $updated = $workflow->sendToCustomer($quotation);

        return response()->json([
            'success' => true,
            'message' => 'Quotation sent to customer successfully.',
            'pdf_url' => $updated->quote_document_path ? asset($updated->quote_document_path) : null,
            'data'    => $updated,
        ]);
    }

    public function messages(Request $request, $quotation_id)
    {
        $quotation = Quotation::with('messages')->find($quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        return response()->json(['success' => true, 'data' => $quotation->messages]);
    }

    public function storeMessage(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'message'     => 'required|string|max:2000',
            'sender_type' => 'nullable|in:customer,staff',
            'customer_id' => 'nullable|integer',
            'user_id'     => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $quotation = Quotation::with('leadDetails.customer')->find($quotation_id);
        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        $senderType = $request->input('sender_type') ?: ($request->filled('customer_id') ? 'customer' : 'staff');
        if ($senderType === 'customer') {
            $customer = Customer::find($request->input('customer_id') ?? $request->input('user_id'));
            $senderId = $customer?->id;
            $senderName = trim(($customer?->first_name ?? '') . ' ' . ($customer?->last_name ?? '')) ?: 'Customer';
        } else {
            $staff = Staff::find($request->input('user_id'));
            $senderId = $staff?->id;
            $senderName = trim(($staff?->first_name ?? '') . ' ' . ($staff?->last_name ?? '')) ?: 'CRM Team';
        }

        $msg = $workflow->addMessage($quotation, $senderType, $senderId, $senderName, $request->input('message'));

        return response()->json(['success' => true, 'message' => 'Message sent successfully.', 'data' => $msg], 201);
    }

    public function downloadPdf(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::find($quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        return $workflow->downloadQuotationPdf($quotation);
    }

    /**
     * Get all barcodes for a quotation (for printing).
     */
    public function barcodes(Request $request, $quotation_id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::with('products')->find($quotation_id);

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        if (in_array($quotation->status, ['accepted', 'converted'])) {
            $workflow->ensureBarcodesForQuotation($quotation);
            $quotation->load('products');
        }

        $barcodes = $quotation->products->map(fn ($p) => [
            'product_id'           => $p->id,
            'audit_device_id'      => $p->audit_device_id,
            'name'                 => $p->name,
            'brand'                => $p->brand,
            'model'                => $p->model_no,
            'serial_number'        => $p->serial_number,
            'barcode_value'        => $p->barcode_value,
            'barcode_image_url'    => $p->barcode_image_url ? asset($p->barcode_image_url) : null,
            'barcode_download_url' => url('api/v1/quotation/barcodes/' . $p->id . '/download'),
            'barcode_type'         => $p->barcode_type,
        ]);

        return response()->json([
            'success'          => true,
            'pdf_download_url' => url('api/v1/quotation/' . $quotation->id . '/barcodes/pdf'),
            'word_download_url'=> url('api/v1/quotation/' . $quotation->id . '/barcodes/word'),
            'data'             => $barcodes,
        ]);
    }

    /**
     * Download single device barcode PNG.
     */
    public function downloadSingleBarcode($product_id, QuotationWorkflowService $workflow)
    {
        $product = QuotationProduct::with('quotation')->find($product_id);
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'Quotation product not found'], 404);
        }

        if ($product->quotation) {
            $workflow->ensureBarcodesForQuotation($product->quotation);
            $product->refresh();
        }

        if (! $product->barcode_image_url || ! file_exists(public_path($product->barcode_image_url))) {
            return response()->json(['success' => false, 'message' => 'Barcode image not found'], 404);
        }

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $product->barcode_value) ?: $product->id;

        return response()->download(
            public_path($product->barcode_image_url),
            'Barcode-' . $safeCode . '.png',
            ['Content-Type' => 'image/png']
        );
    }

    /**
     * Download all quotation barcodes in A4 PDF format.
     */
    public function downloadBarcodesPdf($quotation_id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::find($quotation_id);
        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        return $workflow->downloadBarcodesPdf($quotation);
    }

    /**
     * Download all quotation barcodes in A4 Word (.doc) format.
     */
    public function downloadBarcodesWord($quotation_id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::find($quotation_id);
        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        return $workflow->downloadBarcodesWord($quotation);
    }

    /**
     * Scan a barcode — return full audit + device + warranty + AMC details.
     */
    public function scanBarcode(Request $request, $barcode_value, QuotationWorkflowService $workflow)
    {
        $data = $workflow->lookupByBarcode($barcode_value);
        // Labels printed for AMC contracts carry customer details, so only staff may read them.
        if (! $data && auth('staff_api')->check()) {
            $data = $this->lookupAmcDevice($barcode_value);
        }

        if (! $data) {
            return response()->json(['success' => false, 'message' => 'Device not found for this barcode'], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    /** A device on an AMC contract, by its label or MAC / serial number, with its visit and breakdown history. */
    private function lookupAmcDevice(string $code): ?array
    {
        $code = trim($code);
        $device = \App\Models\AmcProduct::with(['amc.customer', 'amc.customerAddress', 'amc.amcPlan', 'amc.amcScheduleMeetings', 'amc.amcTickets'])
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('mac_address', $code))
            ->latest('id')
            ->first();
        $amc = $device?->amc;
        if (! $amc) {
            return null;
        }
        $address = $amc->customerAddress;

        return [
            'source' => 'amc',
            'barcode_value' => $device->barcode,
            'product_name' => $device->name,
            'brand' => $device->brand,
            'model' => $device->model_no,
            'serial_number' => $device->mac_address,
            'purchase_date' => $device->purchase_date,
            'customer_name' => trim($amc->customer?->first_name.' '.$amc->customer?->last_name),
            'customer_contact' => $amc->customer?->phone,
            'customer_address' => $address ? implode(', ', array_filter([$address->address1, $address->city, $address->pincode])) : null,
            'amc_number' => $amc->request_id,
            'amc_status' => $amc->status,
            'amc_plan_name' => $amc->amcPlan?->plan_name,
            'amc_start_date' => $amc->contractStart()?->toDateString(),
            'amc_valid_till' => $amc->contractEnd()?->toDateString(),
            'history' => $amc->amcScheduleMeetings->map(fn ($v) => [
                'date' => substr((string) ($v->completed_at ?? $v->rescheduled_at ?? $v->scheduled_at), 0, 10),
                'title' => 'AMC visit',
                'status' => $v->status,
                'notes' => $v->report ?: $v->remarks,
            ])->concat($amc->amcTickets->filter(fn ($t) => ! $t->amc_product_id || $t->amc_product_id === $device->id)->map(fn ($t) => [
                'date' => $t->created_at?->toDateString(),
                'title' => "{$t->ticket_no}: {$t->subject}",
                'status' => $t->status,
                'notes' => $t->description,
            ]))->sortByDesc('date')->values()->all(),
        ];
    }
}
