<?php

namespace App\Http\Controllers;

use App\Models\AMC;
use App\Models\AmcPlan;
use App\Models\AuditAssignment;
use App\Models\Engineer;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationAmcDetail;
use App\Models\QuotationEngineerAssignment;
use App\Models\QuotationGroupEngineer;
use App\Models\QuotationInvoice;
use App\Models\QuotationInvoiceItem;
use App\Models\QuotationProduct;
use App\Models\Staff;
use App\Helpers\FileUpload;
use App\Services\QuotationWorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class QuotationController extends Controller
{
    //
    /**
     * Generate unique service ID
     */
    private function generateServiceId()
    {
        // Quotations get their own series: "SRV-" is the service-request number format,
        // so sharing it produced e.g. quotation SRV-2026-0001 next to service request SRV-2026-0001.
        $prefix = 'QT-'.date('Y').'-';
        $last = Quotation::where('quote_number', 'like', $prefix.'%')
            ->orderByRaw('CAST(SUBSTRING(quote_number, ?) AS UNSIGNED) DESC', [strlen($prefix) + 1])
            ->value('quote_number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }

    public function index()
    {
        $quotations = Quotation::with('leadDetails')->get();

        // dd($quotations);
        // return view('/crm/meets/index', compact('meet'));
        return view('/crm/quotation/index', compact('quotations'));
    }

    public function create(Request $request)
    {
        $leads = Lead::with('customer')->latest()->get();
        $quoteId = $this->generateServiceId();
        $amcPlans = AmcPlan::whereIn('status', ['active', 'crm_active'])->get();

        $audit = $request->filled('audit_id')
            ? AuditAssignment::with(['lead.customer', 'devices'])->find($request->query('audit_id'))
            : null;

        $selectedLeadId = $audit?->lead_id ?? $request->query('lead_id');
        $selectedLead = $audit?->lead ?? ($selectedLeadId ? $leads->firstWhere('id', (int) $selectedLeadId) : null);

        $leadNotes = is_string($selectedLead?->notes)
            ? json_decode($selectedLead->notes, true)
            : (is_array($selectedLead?->notes) ? $selectedLead->notes : []);
        $leadNotes = is_array($leadNotes) ? $leadNotes : [];

        $prefilledProducts = [];
        if ($audit && $audit->devices->isNotEmpty()) {
            $prefilledProducts = $audit->devices->map(fn ($device) => $this->mapAuditDeviceToProduct($device))->values()->all();
        } elseif (! empty($leadNotes['products']) && is_array($leadNotes['products'])) {
            $typeMap = ['1' => 'PC', '2' => 'Laptop', '3' => 'Server', '4' => 'Printer'];
            foreach ($leadNotes['products'] as $lp) {
                $devType = $typeMap[(string) ($lp['product_type'] ?? '')] ?? ($lp['product_type'] ?? 'PC');
                $prefilledProducts[] = [
                    'audit_device_id'      => null,
                    'name'                 => $lp['product_name'] ?? trim(($lp['brand_name'] ?? '') . ' ' . ($lp['model_number'] ?? '')),
                    'type'                 => $devType,
                    'device_type'          => $devType,
                    'brand'                => $lp['brand_name'] ?? '',
                    'model_no'             => $lp['model_number'] ?? '',
                    'serial_number'        => '',
                    'os_version'           => '',
                    'sku'                  => '',
                    'hsn'                  => '',
                    'purchase_date'        => ! empty($lp['purchase_date']) ? Carbon::parse($lp['purchase_date'])->format('Y-m-d') : '',
                    'existing_issues'      => '',
                    'description'          => '',
                    'amc_category'         => '',
                    'warranty_status'      => 'unknown',
                    'warranty_type'        => 'none',
                    'warranty_start_date'  => '',
                    'warranty_expiry_date' => '',
                    'warranty_provider'    => '',
                    'warranty_ref_number'  => '',
                    'quantity'             => 1,
                    'unit_price'           => 0,
                    'discount_per_unit'    => 0,
                    'tax_rate'             => 0,
                    'line_total'           => 0,
                ];
            }
        } elseif (! empty($leadNotes['product']) && is_array($leadNotes['product'])) {
            $p = $leadNotes['product'];
            if (! empty($p['name'])) {
                $qty = max(1, (int) ($p['quantity'] ?? 1));
                $prefilledProducts[] = [
                    'audit_device_id'      => null,
                    'name'                 => $p['name'],
                    'type'                 => 'Product',
                    'device_type'          => '',
                    'brand'                => $p['brand'] ?? '',
                    'model_no'             => $p['model'] ?? '',
                    'serial_number'        => '',
                    'os_version'           => '',
                    'sku'                  => '',
                    'hsn'                  => '',
                    'purchase_date'        => '',
                    'existing_issues'      => '',
                    'description'          => $p['requirements'] ?? '',
                    'amc_category'         => '',
                    'warranty_status'      => 'unknown',
                    'warranty_type'        => 'none',
                    'warranty_start_date'  => '',
                    'warranty_expiry_date' => '',
                    'warranty_provider'    => '',
                    'warranty_ref_number'  => '',
                    'quantity'             => $qty,
                    'unit_price'           => 0,
                    'discount_per_unit'    => 0,
                    'tax_rate'             => 0,
                    'line_total'           => 0,
                ];
            }
        }

        $urgencyMap = ['critical' => 'High', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];
        $prefilledAmc = [
            'amc_plan_id'      => $leadNotes['amc_plan_id'] ?? '',
            'plan_start_date'  => $leadNotes['preferred_start_date'] ?? ($leadNotes['service']['preferred_date'] ?? ''),
            'priority_level'   => $urgencyMap[strtolower((string) ($selectedLead?->urgency ?? ''))] ?? '',
            'additional_notes' => $leadNotes['additional_notes'] ?? ($audit?->notes ?? ''),
        ];

        return view('/crm/quotation/create', compact(
            'leads',
            'quoteId',
            'amcPlans',
            'audit',
            'selectedLeadId',
            'selectedLead',
            'prefilledProducts',
            'prefilledAmc'
        ));
    }

    public function store(Request $request, QuotationWorkflowService $workflow)
    {
        if (is_string($request->input('products'))) {
            $request->merge([
                'products' => json_decode($request->input('products'), true) ?? [],
            ]);
        }

        if ($request->filled('plan_duration')) {
            $request->merge([
                'plan_duration' => (int) $request->input('plan_duration'),
            ]);
        }

        $validator = $this->validateQuotation($request);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();
            $lead = Lead::findOrFail($request->lead_id);
            $audit = $request->filled('audit_assignment_id')
                ? AuditAssignment::find($request->audit_assignment_id)
                : null;

            $quotation = new Quotation;
            $quotation->lead_id = $request->lead_id;
            $quotation->audit_assignment_id = $audit?->id;
            $quotation->staff_id = $lead->staff_id
                ?? auth('staff_web')->id()
                ?? $audit?->field_executive_id
                ?? $audit?->assigned_by
                ?? auth()->id()
                ?? 1;
            $quotation->quote_id = $request->quote_id;
            $quotation->quote_number = $request->quote_id;
            $quotation->quote_date = $request->quote_date;
            $quotation->expiry_date = $request->expiry_date;
            $quotation->notes = $request->notes;
            $quotation->terms_conditions = $request->terms_conditions;
            $quotation->total_items = count($request->products);
            $quotation->currency = 'INR';
            $quotation->subtotal = 0;
            $quotation->discount_amount = 0;
            $quotation->tax_amount = 0;
            $quotation->total_amount = 0;
            $quotation->save();

            $this->syncQuotationProductsAndTotals($quotation, $request->products);
            $this->syncQuotationAmcDetail($quotation, $request);

            DB::commit();

            try {
                $workflow->generateQuotationPdf($quotation);
            } catch (\Throwable $e) {
                report($e);
            }

            return response()->json([
                'success' => true,
                'quotation_id' => $quotation->id,
                'message' => 'Quotation added successfully.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function view($id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::with([
            'leadDetails.customer',
            'leadDetails.customerAddress',
            'products.auditDevice',
            'amcDetail.amcPlan',
            'messages',
        ])->findOrFail($id);

        if (in_array($quotation->status, ['accepted', 'converted'])) {
            $workflow->ensureBarcodesForQuotation($quotation);
            $quotation->load('products.auditDevice');
        }

        $engineers = Staff::where('staff_role', 'engineer')->get();

        $invoice = QuotationInvoice::with(['quoteDetails.leadDetails', 'quoteDetails.leadDetails.customerAddress', 'items'])
            ->where('quote_id', $id)
            ->latest()
            ->first();

        return view('/crm/quotation/view', compact('quotation', 'engineers', 'invoice'));
    }

    public function uploadCustomerPo(Request $request, $id)
    {
        $data = $request->validate([
            'customer_po_number' => 'nullable|string|max:100',
            'customer_po' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $quotation = Quotation::findOrFail($id);
        $quotation->customer_po_path = FileUpload::updateFileUpload(
            $request->file('customer_po'),
            (string) $quotation->customer_po_path,
            'uploads/crm/quotation/customer-po'
        );
        $quotation->customer_po_number = $data['customer_po_number'] ?? null;
        $quotation->customer_po_uploaded_at = now();
        $quotation->save();

        return back()->with('success', 'Customer purchase order uploaded successfully.');
    }

    public function edit($id)
    {
        $quotation = Quotation::with([
            'leadDetails.customer',
            'auditAssignment',
            'products',
            'amcDetail.amcPlan',
        ])->findOrFail($id);
        $leads = Lead::with('customer')->latest()->get();
        $amcPlans = AmcPlan::whereIn('status', ['active', 'crm_active'])->get();

        return view('/crm/quotation/edit', compact('quotation', 'leads', 'amcPlans'));
    }

    public function update(Request $request, $id, QuotationWorkflowService $workflow)
    {
        if (is_string($request->input('products'))) {
            $request->merge([
                'products' => json_decode($request->input('products'), true) ?? [],
            ]);
        }

        if ($request->filled('plan_duration')) {
            $request->merge([
                'plan_duration' => (int) $request->input('plan_duration'),
            ]);
        }

        if ($reason = $this->lockedReason(Quotation::findOrFail($id))) {
            return response()->json(['success' => false, 'message' => $reason], 422);
        }

        $validator = $this->validateQuotation($request, (int) $id);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $quotation = Quotation::findOrFail($id);
            $quotation->lead_id = $request->lead_id;
            if ($request->has('audit_assignment_id')) {
                $quotation->audit_assignment_id = $request->audit_assignment_id ?: null;
            }
            $quotation->quote_id = $request->quote_id;
            $quotation->quote_number = $request->quote_id;
            $quotation->quote_date = $request->quote_date;
            $quotation->expiry_date = $request->expiry_date;
            $quotation->notes = $request->notes;
            $quotation->terms_conditions = $request->terms_conditions;
            $quotation->save();

            // Replace products and recalculate totals
            $quotation->products()->delete();
            $this->syncQuotationProductsAndTotals($quotation, $request->products);
            $this->syncQuotationAmcDetail($quotation, $request);

            DB::commit();

            try {
                $workflow->generateQuotationPdf($quotation);
            } catch (\Throwable $e) {
                report($e);
            }

            return response()->json([
                'success' => true,
                'quotation_id' => $quotation->id,
                'message' => 'Quotation updated successfully.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function validateQuotation(Request $request, ?int $quotationId = null)
    {
        $validator = Validator::make($request->all(), [
            'lead_id' => 'required|exists:leads,id',
            'audit_assignment_id' => 'nullable|exists:audit_assignments,id',
            'quote_id' => ['required', 'string', 'max:255',
                Rule::unique('quotations', 'quote_id')->ignore($quotationId), Rule::unique('quotations', 'quote_number')->ignore($quotationId)],
            'quote_date' => 'required|date',
            'expiry_date' => 'required|date|after_or_equal:quote_date',
            'notes' => 'nullable|string',
            'terms_conditions' => 'nullable|string',
            'products' => 'required|array|min:1',
            'products.*.audit_device_id' => 'nullable|integer',
            'products.*.name' => 'required|string',
            'products.*.type' => 'nullable|string',
            'products.*.device_type' => 'nullable|string',
            'products.*.brand' => 'nullable|string',
            'products.*.model_no' => 'nullable|string',
            'products.*.serial_number' => 'nullable|string',
            'products.*.os_version' => 'nullable|string',
            'products.*.sku' => 'nullable|string',
            'products.*.hsn' => 'nullable|string',
            'products.*.unit_price' => 'nullable|numeric|min:0',
            'products.*.quantity' => 'required|integer|min:1',
            'products.*.discount_per_unit' => 'nullable|numeric|min:0',
            'products.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'products.*.purchase_date' => 'nullable|date',
            'products.*.existing_issues' => 'nullable|string',
            'products.*.description' => 'nullable|string',
            'products.*.amc_category' => 'nullable|string',
            'products.*.warranty_status' => 'nullable|string',
            'products.*.warranty_type' => 'nullable|string',
            'products.*.warranty_start_date' => 'nullable|date',
            'products.*.warranty_expiry_date' => 'nullable|date',
            'products.*.warranty_provider' => 'nullable|string',
            'products.*.warranty_ref_number' => 'nullable|string',
            'products.*.line_total' => 'nullable|numeric|min:0',

            'amc_plan_id' => 'nullable|string',
            'plan_duration' => 'nullable|integer|min:0',
            'plan_start_date' => 'nullable|date',
            'total_amount' => 'nullable|numeric|min:0',
            'priority_level' => 'nullable|string',
            'additional_notes' => 'nullable|string',
        ], [
            'quote_id.unique' => 'This quotation number is already used. Enter another one.',
            'expiry_date.after_or_equal' => 'The expiry date cannot be before the quotation date.',
        ]);

        return $validator->after(function ($validator) use ($request) {
            foreach ((array) $request->input('products') as $product) {
                if (is_array($product) && is_numeric($product['discount_per_unit'] ?? null) && (float) $product['discount_per_unit'] > (float) ($product['unit_price'] ?? 0)) {
                    $validator->errors()->add('products', 'The discount on '.($product['name'] ?? 'a product').' is more than its price.');
                }
            }
        });
    }

    /** Why this quotation can no longer be changed, or null when it can. */
    private function lockedReason(Quotation $quotation): ?string
    {
        return QuotationInvoice::where('quote_id', $quotation->id)->exists() ? 'An invoice was already made from this quotation, so it cannot be changed or deleted.' : null;
    }

    private function syncQuotationProductsAndTotals(Quotation $quotation, array $products): void
    {
        $subtotal = 0;
        $taxAmount = 0;
        $discount = 0;
        $total = 0;

        foreach ($products as $index => $productData) {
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

            $quotationProduct = new QuotationProduct;
            $quotationProduct->quotation_id = $quotation->id;
            $quotationProduct->audit_device_id = ! empty($productData['audit_device_id']) ? (int) $productData['audit_device_id'] : null;
            $quotationProduct->name = $productData['name'] ?? null;
            $quotationProduct->type = $productData['type'] ?? ($productData['device_type'] ?? null);
            $quotationProduct->device_type = $productData['device_type'] ?? ($productData['type'] ?? null);
            $quotationProduct->brand = $productData['brand'] ?? null;
            $quotationProduct->model_no = $productData['model_no'] ?? null;
            $quotationProduct->serial_number = $productData['serial_number'] ?? null;
            $quotationProduct->os_version = $productData['os_version'] ?? null;
            $quotationProduct->sku = $productData['sku'] ?? null;
            $quotationProduct->hsn = $productData['hsn'] ?? null;
            $quotationProduct->purchase_date = ! empty($productData['purchase_date']) ? $productData['purchase_date'] : null;
            $quotationProduct->existing_issues = $productData['existing_issues'] ?? null;
            $quotationProduct->description = $productData['description'] ?? null;
            $quotationProduct->amc_category = $productData['amc_category'] ?? null;
            $quotationProduct->warranty_status = $productData['warranty_status'] ?? null;
            $quotationProduct->warranty_type = $productData['warranty_type'] ?? null;
            $quotationProduct->warranty_start_date = ! empty($productData['warranty_start_date']) ? $productData['warranty_start_date'] : null;
            $quotationProduct->warranty_expiry_date = ! empty($productData['warranty_expiry_date']) ? $productData['warranty_expiry_date'] : null;
            $quotationProduct->warranty_provider = $productData['warranty_provider'] ?? null;
            $quotationProduct->warranty_ref_number = $productData['warranty_ref_number'] ?? null;
            $quotationProduct->quantity = $qty;
            $quotationProduct->unit_price = $unitPrice;
            $quotationProduct->discount_per_unit = $discountPerUnit;
            $quotationProduct->tax_rate = $taxRate;
            $quotationProduct->line_total = $lineTotal;
            $quotationProduct->sort_order = $index;
            $quotationProduct->save();

            $subtotal += $unitPrice * $qty;
            $discount += $discountPerUnit * $qty;
            $taxAmount += $lineTax;
            $total += $lineTotal;
        }

        $quotation->total_items = count($products);
        $quotation->subtotal = $subtotal;
        $quotation->discount_amount = $discount;
        $quotation->tax_amount = $taxAmount;
        $quotation->total_amount = $total;
        $quotation->save();
    }

    private function syncQuotationAmcDetail(Quotation $quotation, Request $request): void
    {
        if (! $request->filled('amc_plan_id')) {
            $quotation->amcDetail()->delete();
            return;
        }

        $amcPlan = AmcPlan::find($request->amc_plan_id);
        $duration = (int) ($request->input('plan_duration') ?: ($amcPlan->duration ?? 12));
        $startDate = Carbon::parse($request->input('plan_start_date') ?: now()->toDateString());
        $endDate = $startDate->copy()->addMonths($duration);
        $totalAmount = ($request->filled('total_amount') && (float) $request->input('total_amount') > 0)
            ? (float) $request->input('total_amount')
            : ((float) ($amcPlan->total_cost ?? 0) + (float) ($quotation->total_amount ?? 0));

        $quotation->amcDetail()->updateOrCreate(
            ['quotation_id' => $quotation->id],
            [
                'amc_plan_id'      => $request->amc_plan_id,
                'plan_duration'    => $duration,
                'plan_start_date'  => $startDate->toDateString(),
                'plan_end_date'    => $endDate->toDateString(),
                'total_amount'     => $totalAmount,
                'priority_level'   => $request->input('priority_level') ?: 'Medium',
                'additional_notes' => $request->input('additional_notes'),
            ]
        );
    }

    private function mapAuditDeviceToProduct($device): array
    {
        $unitPrice = (float) ($device->amc_suggested_price ?? 0);

        return [
            'audit_device_id'      => $device->id,
            'name'                 => trim(($device->brand ?? '') . ' ' . ($device->model ?: $device->device_type)),
            'type'                 => $device->device_type ?? 'PC',
            'device_type'          => $device->device_type ?? 'PC',
            'brand'                => $device->brand ?? '',
            'model_no'             => $device->model ?? '',
            'serial_number'        => $device->serial_number ?? '',
            'os_version'           => $device->os_version ?? '',
            'sku'                  => '',
            'hsn'                  => '',
            'purchase_date'        => $device->purchase_date ? Carbon::parse($device->purchase_date)->format('Y-m-d') : '',
            'existing_issues'      => $device->existing_issues ?? '',
            'description'          => $device->installed_software ? ('Software: ' . $device->installed_software) : '',
            'amc_category'         => '',
            'warranty_status'      => $device->warranty_status ?? 'unknown',
            'warranty_type'        => $device->warranty_type ?? 'none',
            'warranty_start_date'  => $device->warranty_start_date ? Carbon::parse($device->warranty_start_date)->format('Y-m-d') : '',
            'warranty_expiry_date' => $device->warranty_expiry_date ? Carbon::parse($device->warranty_expiry_date)->format('Y-m-d') : '',
            'warranty_provider'    => $device->warranty_provider ?? '',
            'warranty_ref_number'  => $device->warranty_ref_number ?? '',
            'quantity'             => 1,
            'unit_price'           => $unitPrice,
            'discount_per_unit'    => 0,
            'tax_rate'             => 0,
            'line_total'           => $unitPrice,
        ];
    }

    public function delete($id)
    {
        $quotation = Quotation::findOrFail($id);
        if ($reason = $this->lockedReason($quotation)) {
            return redirect()->route('quotation.index')->with('error', $reason);
        }
        if (in_array($quotation->status, ['accepted', 'converted'], true)) {
            return redirect()->route('quotation.index')->with('error', 'The customer accepted this quotation, so it cannot be deleted.');
        }

        // Delete related products and AMC details (cascade should handle this automatically via FK constraints)
        // But we'll do it explicitly to ensure data integrity
        $quotation->products()->delete();
        $quotation->amcDetail()->delete();

        // Delete the quotation
        $quotation->delete();

        return redirect()->route('quotation.index')->with('success', 'Quotation deleted successfully.');
    }

    public function storeOrUpdateAmcDetail(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amc_plan_id' => 'required|string',
            'plan_duration' => 'required|integer|min:0',
            'plan_start_date' => 'required|date',
            'total_amount' => 'required|numeric|min:0',
            'priority_level' => 'required|string',
            'additional_notes' => 'required|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', $validator->errors());
        }

        $amcPlanDetail = QuotationAmcDetail::where('id', $request->amc_plan_id)->first();

        if (! $amcPlanDetail) {
            return redirect()->back()->with('error', 'AMC details not found.');
        }

        $amcPlanDetail->plan_duration = $request->plan_duration;
        $amcPlanDetail->plan_start_date = $request->plan_start_date;
        $amcPlanDetail->total_amount = $request->total_amount;
        $amcPlanDetail->priority_level = $request->priority_level;
        $amcPlanDetail->additional_notes = $request->additional_notes;
        $amcPlanDetail->save();

        return redirect()->back()->with('success', 'AMC details updated successfully.');
    }

    /**
     * Assign engineer(s) to quotation
     */
    public function assignEngineer(Request $request)
    {
        // Remove engineer_id if assignment_type is Group to avoid validation error
        if ($request->assignment_type === 'Group') {
            $request->request->remove('engineer_id');
        }

        $validator = Validator::make($request->all(), [
            'quotation_id' => 'required|exists:quotations,id',
            'assignment_type' => 'required|in:Individual,Group',
            'engineer_id' => 'required_if:assignment_type,Individual|exists:engineers,id',
            'group_name' => 'required_if:assignment_type,Group',
            'engineer_ids' => 'required_if:assignment_type,Group|array',
            'engineer_ids.*' => 'exists:engineers,id',
            'supervisor_id' => 'required_if:assignment_type,Group|exists:engineers,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Deactivate any existing active assignments
            QuotationEngineerAssignment::where('quotation_id', $request->quotation_id)
                ->where('status', 'Active')
                ->update(['status' => 'Inactive']);

            if ($request->assignment_type === 'Individual') {
                // Individual assignment
                $assignment = QuotationEngineerAssignment::create([
                    'quotation_id' => $request->quotation_id,
                    'assignment_type' => 'Individual',
                    'engineer_id' => $request->engineer_id,
                    'status' => 'Active',
                    'assigned_at' => now(),
                ]);

                $engineer = Engineer::find($request->engineer_id);
                $message = 'Engineer '.$engineer->first_name.' '.$engineer->last_name.' assigned successfully';
            } else {
                // Group assignment
                $assignment = QuotationEngineerAssignment::create([
                    'quotation_id' => $request->quotation_id,
                    'assignment_type' => 'Group',
                    'group_name' => $request->group_name,
                    'supervisor_id' => $request->supervisor_id,
                    'status' => 'Active',
                    'assigned_at' => now(),
                ]);

                // Add group members
                foreach ($request->engineer_ids as $engineerId) {
                    QuotationGroupEngineer::create([
                        'assignment_id' => $assignment->id,
                        'engineer_id' => $engineerId,
                        'is_supervisor' => ($engineerId == $request->supervisor_id),
                    ]);
                }

                $message = 'Group "'.$request->group_name.'" assigned successfully with '.count($request->engineer_ids).' engineers';
            }

            DB::commit();

            // Load relationships for response
            $assignment->load(['engineer', 'supervisor', 'groupEngineers']);

            return response()->json([
                'success' => true,
                'message' => $message,
                'assignment' => $assignment,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error assigning engineer: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a new product for a quotation
     */
    public function storeProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'quotation_id' => 'required|exists:quotations,id',
            'name' => 'required|string',
            'type' => 'nullable|string',
            'brand' => 'nullable|string',
            'model_no' => 'nullable|string',
            'sku' => 'nullable|string',
            'hsn' => 'nullable|string',
            'quantity' => 'required|integer|min:1',
            'purchase_date' => 'nullable|date',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $product = QuotationProduct::create([
                'quotation_id' => $request->quotation_id,
                'name' => $request->name,
                'type' => $request->type,
                'brand' => $request->brand,
                'model_no' => $request->model_no,
                'sku' => $request->sku,
                'hsn' => $request->hsn,
                'quantity' => $request->quantity,
                'purchase_date' => $request->purchase_date,
                'description' => $request->description,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Product added successfully',
                'product' => $product,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error adding product: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update an existing product
     */
    public function updateProduct(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'type' => 'nullable|string',
            'brand' => 'nullable|string',
            'model_no' => 'nullable|string',
            'sku' => 'nullable|string',
            'hsn' => 'nullable|string',
            'purchase_date' => 'nullable|date',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $product = QuotationProduct::findOrFail($id);
            $product->update([
                'name' => $request->name,
                'type' => $request->type,
                'brand' => $request->brand,
                'model_no' => $request->model_no,
                'sku' => $request->sku,
                'hsn' => $request->hsn,
                'quantity' => $request->quantity,
                'purchase_date' => $request->purchase_date,
                'description' => $request->description,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Product updated successfully',
                'product' => $product,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating product: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a product
     */
    public function deleteProduct($id)
    {
        try {
            $product = QuotationProduct::findOrFail($id);
            $product->delete();

            return response()->json([
                'success' => true,
                'message' => 'Product deleted successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting product: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update quotation status
     */
    public function updateStatus(Request $request, $id, QuotationWorkflowService $workflow)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:draft,sent,accepted,converted',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $quotation = Quotation::findOrFail($id);
            $oldStatus = $quotation->status;

            if (in_array($oldStatus, ['accepted', 'converted'], true) && in_array($request->status, ['draft', 'sent'], true)) {
                return response()->json(['success' => false, 'message' => 'The customer already accepted this quotation, so it cannot go back to '.$request->status.'.'], 422);
            }
            if ($request->status === 'converted' && ! in_array($oldStatus, ['accepted', 'converted'], true)) {
                return response()->json(['success' => false, 'message' => 'Only an accepted quotation can be converted.'], 422);
            }
            if ($oldStatus === $request->status && $oldStatus !== 'sent') {
                return response()->json(['success' => true, 'message' => 'The quotation is already '.$oldStatus.'.', 'status' => $oldStatus]);
            }

            if ($request->status === 'sent') {
                $workflow->sendToCustomer($quotation);
            } elseif ($request->status === 'accepted') {
                $workflow->acceptByCustomer($quotation);
            } else {
                $quotation->status = $request->status;
                $quotation->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'Quotation status updated from '.$oldStatus.' to '.$request->status.' successfully',
                'status' => $quotation->fresh()->status,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating status: '.$e->getMessage(),
            ], 500);
        }
    }

    public function sendToCustomer(Request $request, $id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::findOrFail($id);
        $workflow->sendToCustomer($quotation);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Quotation sent to customer website and mobile app.',
            ]);
        }

        return redirect()->back()->with('success', 'Quotation sent to customer (My Account & Mobile App).');
    }

    public function storeMessage(Request $request, $id, QuotationWorkflowService $workflow)
    {
        $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $quotation = Quotation::findOrFail($id);
        $staff = auth('staff_web')->user() ?? auth()->user();
        $senderName = trim(($staff?->first_name ?? '').' '.($staff?->last_name ?? '')) ?: ($staff?->name ?? 'CRM Team');

        $msg = $workflow->addMessage(
            $quotation,
            'staff',
            $staff?->id,
            $senderName,
            $request->input('message')
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Message sent to customer.',
                'data'    => $msg,
            ]);
        }

        return redirect()->back()->with('success', 'Message sent to customer.');
    }

    public function downloadPdf($id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::findOrFail($id);

        return $workflow->downloadQuotationPdf($quotation);
    }

    public function printBarcodes($id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::with(['leadDetails.customer', 'products.auditDevice'])->findOrFail($id);

        if (in_array($quotation->status, ['accepted', 'converted'])) {
            $workflow->ensureBarcodesForQuotation($quotation);
            $quotation->load('products.auditDevice');
        }

        return view('crm.quotation.barcodes', compact('quotation'));
    }

    public function downloadProductBarcode($productId, QuotationWorkflowService $workflow)
    {
        $product = QuotationProduct::with('quotation')->findOrFail($productId);

        if ($product->quotation) {
            $workflow->ensureBarcodesForQuotation($product->quotation);
            $product->refresh();
        }

        abort_unless($product->barcode_image_url && file_exists(public_path($product->barcode_image_url)), 404, 'Barcode image not found.');

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $product->barcode_value) ?: $product->id;

        return response()->download(
            public_path($product->barcode_image_url),
            'Barcode-' . $safeCode . '.png',
            ['Content-Type' => 'image/png']
        );
    }

    public function downloadBarcodesPdf($id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::findOrFail($id);

        return $workflow->downloadBarcodesPdf($quotation);
    }

    public function downloadBarcodesWord($id, QuotationWorkflowService $workflow)
    {
        $quotation = Quotation::findOrFail($id);

        return $workflow->downloadBarcodesWord($quotation);
    }

    /**
     * Show generate invoice form prefilled from quotation
     */
    public function generateInvoice($id)
    {
        $quotation = Quotation::with(['leadDetails', 'leadDetails.customerAddress', 'products', 'amcData'])->findOrFail($id);

        // if invoice exists, pass it to the view for editing
        $invoice = QuotationInvoice::where('quote_id', $id)->latest()->first();

        return view('/crm/quotation/generate_invoice', compact('quotation', 'invoice'));
    }

    /**
     * View invoice page
     */
    public function viewInvoice($id)
    {
        $invoice = QuotationInvoice::with(['quoteDetails.leadDetails', 'quoteDetails.leadDetails.customerAddress', 'items'])
            ->where('quote_id', $id)
            ->first();

        if (! $invoice) {
            return redirect()->route('quotation.view', $id)->with('error', 'Invoice not found.');
        }

        return view('/crm/quotation/view_invoice', compact('invoice'));
    }

    /**
     * Store generated invoice (draft or sent)
     */
    public function storeInvoice(Request $request, $id)
    {
        $quotation = Quotation::with(['leadDetails', 'leadDetails.customerAddress', 'products'])->findOrFail($id);
        $validator = Validator::make($request->all(), [
            'invoice_number' => 'nullable|string',
            'invoice_date' => 'required|date',
            'due_date' => 'required|date',
            'billing_address' => 'nullable|string',
            'shipping_address' => 'nullable|string',
            'payment_method' => 'nullable|string',
            'tax_amount' => 'required|numeric|min:0',
            'total_discount' => 'required|numeric|min:0',
            'round_off' => 'required|numeric',
            'grand_total' => 'required|numeric|min:0',
            'status' => 'nullable|in:draft,sent',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // check if invoice already exists for this quotation
        $existing = QuotationInvoice::where('quote_id', $quotation->id)->latest()->first();

        // Generate invoice number if not provided
        $invoiceNumber = $request->input('invoice_number') ?: ($existing->invoice_number ?? 'INV-'.time());

        if ($existing) {
            $invoice = $existing;
        } else {
            $invoice = new QuotationInvoice;
        }

        $invoice->invoice_number = $invoiceNumber;
        $invoice->invoice_date = $request->invoice_date;
        $invoice->due_date = $request->due_date;
        $invoice->quote_id = $quotation->id;
        $invoice->customer_id = $quotation->leadDetails->customer->id ?? null;
        $invoice->staff_id = $quotation->staff_id ?? auth()->id();
        $invoice->amc_plan_id = $quotation->amcDetail->first()->amc_plan_id ?? null;
        $invoice->total_items = $quotation->products->count();
        $invoice->subtotal = $quotation->amcData->total_amount ?? $quotation->subtotal ?? 0;
        $invoice->total_discount = $request->total_discount ?? 0;
        $invoice->total_tax = $request->tax_amount ?? 0;
        $invoice->round_off = $request->round_off ?? 0;
        // Same sum the form shows; not taken from the browser.
        $invoice->grand_total = max(0, round($invoice->subtotal + $invoice->total_tax - $invoice->total_discount + $invoice->round_off, 2));
        $invoice->currency = $quotation->currency ?? 'INR';
        $invoice->status = $request->status ?: 'draft';
        $invoice->notes = $request->notes ?? $invoice->notes;
        $invoice->terms_and_conditions = $request->terms_and_conditions ? true : false;
        // Re-saving an invoice must not wipe payments already received.
        $paid = round((float) ($existing->paid_amount ?? 0), 2);
        $invoice->paid_amount = $paid;
        $invoice->payment_status = $paid <= 0 ? 'unpaid' : ($paid >= (float) $invoice->grand_total ? 'paid' : 'partial');
        $invoice->payment_method = $request->payment_method ?? $invoice->payment_method;
        $address = $quotation->leadDetails?->customerAddress;
        $defaultAddress = $address ? implode(', ', array_filter([$address->address1, $address->address2, $address->city, $address->state, $address->pincode])) : null;
        $invoice->billing_address = $request->billing_address ?? $defaultAddress;
        $invoice->shipping_address = $request->shipping_address ?? $defaultAddress;
        $invoice->paid_at = $paid > 0 ? ($existing->paid_at ?? now()) : null;
        $invoice->save();
        // remove existing items if updating
        if ($existing) {
            QuotationInvoiceItem::where('quotation_invoice_id', $existing->id)->delete();
        }

        // Create invoice items from quotation products
        foreach ($quotation->products as $product) {
            $unitPrice = $product->unit_price ?? $product->price ?? 0;
            $discountPerUnit = $product->discount_per_unit ?? 0;
            $taxRate = $product->tax_rate ?? $product->tax ?? 0;
            $quantity = $product->quantity ?? 1;

            $lineSubtotal = ($unitPrice - $discountPerUnit) * $quantity;
            $taxAmount = ($lineSubtotal * $taxRate) / 100;
            $lineTotal = $lineSubtotal + $taxAmount;

            QuotationInvoiceItem::create([
                'quotation_invoice_id' => $invoice->id,
                'quotation_products_id' => $product->id ?? null,
                // Snapshot product fields (new schema)
                'name' => $product->name ?? $product->product_name ?? null,
                'type' => $product->type ?? null,
                'brand' => $product->brand ?? null,
                'model_no' => $product->model_no ?? null,
                'sku' => $product->sku ?? null,
                'hsn' => $product->hsn ?? $product->hsn_code ?? null,
                'purchase_date' => $product->purchase_date ?? null,
                'description' => $product->description ?? $product->product_description ?? null,

                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_per_unit' => $discountPerUnit,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'line_subtotal' => $lineSubtotal,
                'line_total' => $lineTotal,
            ]);
        }

        // Generate PDF if status is 'sent' (again on re-send, so it matches the saved invoice)
        if ($invoice->status === 'sent') {
            $pdfPath = $this->generateInvoicePdf($invoice);
            $invoice->invoice_pdf = $pdfPath;
            $invoice->save();
        }

        // redirect back to quotation view so buttons update
        return redirect()->route('quotation.view', $quotation->id)->with('success', 'Invoice has been '.($invoice->status === 'sent' ? 'sent' : 'saved as draft'));
    }

    /**
     * Generate PDF for an invoice and store it
     */
    private function generateInvoicePdf($invoice)
    {
        // Reload with relationships for PDF generation
        $invoice->load(['quoteDetails.leadDetails.customerAddress', 'items']);

        // Create PDF
        $pdf = Pdf::loadView('crm.quotation.invoice_pdf', ['invoice' => $invoice])
            ->setPaper('a4', 'portrait');

        // Define storage path
        $filename = 'invoices/'.$invoice->invoice_number.'_'.time().'.pdf';

        // Store on the public disk so the saved path opens under /storage
        Storage::disk('public')->put($filename, $pdf->output());

        // Return the path to store in database
        return $filename;
    }
}
