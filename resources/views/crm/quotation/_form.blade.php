@php
    $isEdit = isset($quotation);
    $formAction = $isEdit ? route('quotation.update', $quotation->id) : route('quotation.store');
    $activeAudit = $isEdit ? $quotation->auditAssignment : ($audit ?? null);
    $activeLeadId = old('lead_id', $isEdit ? $quotation->lead_id : ($selectedLeadId ?? ''));
    $activeQuoteId = old('quote_id', $isEdit ? $quotation->quote_id : $quoteId);
    $activeQuoteDate = old('quote_date', $isEdit ? ($quotation->quote_date ? \Carbon\Carbon::parse($quotation->quote_date)->format('Y-m-d') : '') : now()->format('Y-m-d'));
    $activeExpiryDate = old('expiry_date', $isEdit ? ($quotation->expiry_date ? \Carbon\Carbon::parse($quotation->expiry_date)->format('Y-m-d') : '') : now()->addDays(15)->format('Y-m-d'));
    $activeNotes = old('notes', $isEdit ? $quotation->notes : '');
    $activeTerms = old('terms_conditions', $isEdit ? $quotation->terms_conditions : '');

    $existingAmc = $isEdit ? ($quotation->amcData ?? $quotation->amcDetail->first()) : null;
    $activeAmcPlanId = old('amc_plan_id', $existingAmc?->amc_plan_id ?? ($prefilledAmc['amc_plan_id'] ?? ''));
    $activePlanDuration = old('plan_duration', $existingAmc?->plan_duration ?? '');
    $activePlanStart = old('plan_start_date', $existingAmc?->plan_start_date ? \Carbon\Carbon::parse($existingAmc->plan_start_date)->format('Y-m-d') : ($prefilledAmc['plan_start_date'] ?? ''));
    $activeAmcTotal = old('total_amount', $existingAmc?->total_amount ?? '');
    $activePriority = old('priority_level', $existingAmc?->priority_level ?? ($prefilledAmc['priority_level'] ?? ''));
    $activeAmcNotes = old('additional_notes', $existingAmc?->additional_notes ?? ($prefilledAmc['additional_notes'] ?? ''));

    $initialProducts = $isEdit
        ? $quotation->products->map(function ($p) {
            return [
                'audit_device_id'      => $p->audit_device_id,
                'name'                 => $p->name ?? '',
                'type'                 => $p->type ?? ($p->device_type ?? ''),
                'device_type'          => $p->device_type ?? ($p->type ?? ''),
                'brand'                => $p->brand ?? '',
                'model_no'             => $p->model_no ?? '',
                'serial_number'        => $p->serial_number ?? '',
                'os_version'           => $p->os_version ?? '',
                'sku'                  => $p->sku ?? '',
                'hsn'                  => $p->hsn ?? '',
                'purchase_date'        => $p->purchase_date ? \Carbon\Carbon::parse($p->purchase_date)->format('Y-m-d') : '',
                'existing_issues'      => $p->existing_issues ?? '',
                'description'          => $p->description ?? '',
                'amc_category'         => $p->amc_category ?? '',
                'warranty_status'      => $p->warranty_status ?? 'unknown',
                'warranty_type'        => $p->warranty_type ?? 'none',
                'warranty_start_date'  => $p->warranty_start_date ? \Carbon\Carbon::parse($p->warranty_start_date)->format('Y-m-d') : '',
                'warranty_expiry_date' => $p->warranty_expiry_date ? \Carbon\Carbon::parse($p->warranty_expiry_date)->format('Y-m-d') : '',
                'warranty_provider'    => $p->warranty_provider ?? '',
                'warranty_ref_number'  => $p->warranty_ref_number ?? '',
                'quantity'             => (int) ($p->quantity ?? 1),
                'unit_price'           => (float) ($p->unit_price ?? 0),
                'discount_per_unit'    => (float) ($p->discount_per_unit ?? 0),
                'tax_rate'             => (float) ($p->tax_rate ?? 0),
                'line_total'           => (float) ($p->line_total ?? 0),
            ];
        })->values()->all()
        : ($prefilledProducts ?? []);
@endphp

@if ($activeAudit)
    <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <i class="fas fa-clipboard-check me-2"></i>
            <strong>Linked Audit #{{ $activeAudit->id }}</strong>
            &nbsp;|&nbsp; <strong>Lead:</strong> {{ $activeAudit->lead->lead_number ?? ('#' . $activeAudit->lead_id) }}
            &nbsp;|&nbsp; <strong>Client:</strong> {{ $activeAudit->lead->customer->first_name ?? '' }} {{ $activeAudit->lead->customer->last_name ?? '' }}
            &nbsp;|&nbsp; <strong>Audited Devices:</strong> {{ $activeAudit->devices->count() }}
        </div>
        <a href="{{ route('audit.view', $activeAudit->id) }}" class="btn btn-sm btn-outline-primary">
            <i class="fas fa-arrow-left me-1"></i> View Audit Report
        </a>
    </div>
@endif

<form id="quotationForm" action="{{ $formAction }}" method="POST">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    <input type="hidden" name="audit_assignment_id" value="{{ $activeAudit?->id }}">

    {{-- ═══════════════════════════════════════════════════════════
         CARD 1: Lead & Quotation Information
    ═══════════════════════════════════════════════════════════ --}}
    <div class="card">
        <div class="card-header border-bottom-dashed">
            <h5 class="card-title mb-0">Lead &amp; Quotation Information</h5>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="lead_id" class="form-label">Lead / Customer <span class="text-danger">*</span></label>
                    <select required name="lead_id" id="lead_id" class="form-select w-100">
                        <option value="" disabled {{ !$activeLeadId ? 'selected' : '' }}>-- Select Lead --</option>
                        @foreach ($leads as $lead)
                            <option value="{{ $lead->id }}" {{ (string) $activeLeadId === (string) $lead->id ? 'selected' : '' }}>
                                {{ $lead->lead_number ?? ('#' . $lead->id) }} — {{ trim(($lead->customer->first_name ?? '') . ' ' . ($lead->customer->last_name ?? '')) ?: 'Unknown Customer' }}
                                @if ($lead->customer?->phone) ({{ $lead->customer->phone }}) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-6">
                    <label for="quote_id" class="form-label">Quotation ID <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="quote_id" id="quote_id" value="{{ $activeQuoteId }}" readonly>
                </div>

                <div class="col-md-6">
                    <label for="quote_date" class="form-label">Quotation Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="quote_date" id="quote_date" value="{{ $activeQuoteDate }}" required>
                </div>

                <div class="col-md-6">
                    <label for="expiry_date" class="form-label">Expiration Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="expiry_date" id="expiry_date" value="{{ $activeExpiryDate }}" required>
                </div>

                <div class="col-md-6">
                    <label for="quotation_notes" class="form-label">Quotation Notes</label>
                    <textarea name="notes" id="quotation_notes" class="form-control" rows="2" placeholder="Internal or client-facing notes...">{{ $activeNotes }}</textarea>
                </div>

                <div class="col-md-6">
                    <label for="terms_conditions" class="form-label">Terms &amp; Conditions</label>
                    <textarea name="terms_conditions" id="terms_conditions" class="form-control" rows="2" placeholder="Payment, validity, SLA terms...">{{ $activeTerms }}</textarea>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         CARD 2: Quotation Items / Devices Table (Pre-filled from Audit)
    ═══════════════════════════════════════════════════════════ --}}
    <div class="card product-table-section mt-3">
        <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="card-title mb-0">
                    Quotation Products / Audited Devices
                    <span class="badge bg-primary ms-2" id="products-count-badge">0</span>
                </h5>
                <small class="text-muted">Adjust pricing, discount, or tax inline, or click Edit for full device/warranty details.</small>
            </div>
            <button type="button" class="btn btn-success btn-sm" id="open-product-editor-btn">
                <i class="mdi mdi-plus me-1"></i> Add Product / Device
            </button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Device / Product</th>
                            <th>Type</th>
                            <th>Serial / OS</th>
                            <th>Warranty</th>
                            <th style="width:120px;">Unit Price (₹)</th>
                            <th style="width:85px;">Qty</th>
                            <th style="width:105px;">Disc/Unit (₹)</th>
                            <th style="width:85px;">Tax (%)</th>
                            <th>Line Total (₹)</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="products-table-body"></tbody>
                </table>
            </div>

            <div class="row mt-3" id="products-summary-row" style="display: none;">
                <div class="col-md-6"></div>
                <div class="col-md-6">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <td class="text-muted">Subtotal:</td>
                            <td class="text-end fw-semibold" id="summary-subtotal">₹0.00</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Total Discount:</td>
                            <td class="text-end fw-semibold text-danger" id="summary-discount">- ₹0.00</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Total Tax:</td>
                            <td class="text-end fw-semibold" id="summary-tax">₹0.00</td>
                        </tr>
                        <tr class="border-top">
                            <td class="fw-bold fs-6">Items Grand Total:</td>
                            <td class="text-end fw-bold fs-6 text-success" id="summary-total">₹0.00</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         CARD 3: Add / Edit Product or Device Form (Opens on click)
    ═══════════════════════════════════════════════════════════ --}}
    <div class="card pb-3 mt-3 border-success" id="product-editor-card" style="display: none;">
        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center bg-light">
            <h5 class="card-title mb-0" id="product-editor-title">Add Product / Device</h5>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="cancel-product-edit-btn">
                <i class="mdi mdi-close me-1"></i> Close
            </button>
        </div>
        <div class="card-body">
            <input type="hidden" id="item_audit_device_id" value="">

            <div class="row g-3">
                <div class="col-md-4">
                    <label for="item_name" class="form-label">Product / Device Name <span class="text-danger">*</span></label>
                    <input type="text" id="item_name" class="form-control" placeholder="e.g. Dell OptiPlex 7090">
                </div>

                <div class="col-md-4">
                    <label for="item_type" class="form-label">Device / Item Type</label>
                    <input type="text" id="item_type" list="device_type_options" class="form-control" placeholder="PC, Laptop, Server, Printer, Service...">
                    <datalist id="device_type_options">
                        <option value="PC">
                        <option value="Laptop">
                        <option value="Server">
                        <option value="Printer">
                        <option value="Other">
                        <option value="Equipment">
                        <option value="Service">
                    </datalist>
                </div>

                <div class="col-md-4">
                    <label for="item_brand" class="form-label">Brand</label>
                    <input type="text" id="item_brand" class="form-control" placeholder="Dell, HP, Lenovo...">
                </div>

                <div class="col-md-3">
                    <label for="item_model_no" class="form-label">Model No.</label>
                    <input type="text" id="item_model_no" class="form-control" placeholder="Enter Model Number">
                </div>

                <div class="col-md-3">
                    <label for="item_serial_number" class="form-label">Serial Number</label>
                    <input type="text" id="item_serial_number" class="form-control" placeholder="Device Serial No">
                </div>

                <div class="col-md-3">
                    <label for="item_os_version" class="form-label">OS / Version</label>
                    <input type="text" id="item_os_version" class="form-control" placeholder="Windows 11 Pro...">
                </div>

                <div class="col-md-3">
                    <label for="item_purchase_date" class="form-label">Purchase Date</label>
                    <input type="date" id="item_purchase_date" class="form-control">
                </div>

                <div class="col-md-3">
                    <label for="item_sku" class="form-label">SKU</label>
                    <input type="text" id="item_sku" class="form-control" placeholder="Enter SKU">
                </div>

                <div class="col-md-3">
                    <label for="item_hsn" class="form-label">HSN / SAC Code</label>
                    <input type="text" id="item_hsn" class="form-control" placeholder="Enter HSN Code">
                </div>

                <div class="col-md-3">
                    <label for="item_amc_category" class="form-label">AMC Category</label>
                    <input type="text" id="item_amc_category" list="amc_category_options" class="form-control" placeholder="Comprehensive, Non-Comprehensive...">
                    <datalist id="amc_category_options">
                        <option value="Comprehensive">
                        <option value="Non-Comprehensive">
                        <option value="Preventive">
                        <option value="On-Call">
                    </datalist>
                </div>

                <div class="col-md-3">
                    <label for="item_quantity" class="form-label">Quantity <span class="text-danger">*</span></label>
                    <input type="number" id="item_quantity" class="form-control" min="1" value="1">
                </div>

                <div class="col-md-3">
                    <label for="item_unit_price" class="form-label">Unit / AMC Price (₹)</label>
                    <input type="number" id="item_unit_price" class="form-control" min="0" step="0.01" value="0">
                </div>

                <div class="col-md-3">
                    <label for="item_discount_per_unit" class="form-label">Discount / Unit (₹)</label>
                    <input type="number" id="item_discount_per_unit" class="form-control" min="0" step="0.01" value="0">
                </div>

                <div class="col-md-3">
                    <label for="item_tax_rate" class="form-label">Tax Rate (%)</label>
                    <input type="number" id="item_tax_rate" class="form-control" min="0" step="0.01" value="0">
                </div>

                <div class="col-md-3">
                    <label for="item_line_total" class="form-label">Line Total (₹)</label>
                    <input type="number" id="item_line_total" class="form-control" step="0.01" readonly value="0.00">
                </div>

                {{-- Warranty Details --}}
                <div class="col-12">
                    <hr class="my-1">
                    <small class="text-muted fw-semibold">Manufacturer Warranty Details (from Audit / Device)</small>
                </div>

                <div class="col-md-2">
                    <label for="item_warranty_status" class="form-label">Warranty Status</label>
                    <select id="item_warranty_status" class="form-select">
                        <option value="unknown">Unknown</option>
                        <option value="in_warranty">In Warranty</option>
                        <option value="expired">Expired</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="item_warranty_type" class="form-label">Warranty Type</label>
                    <select id="item_warranty_type" class="form-select">
                        <option value="none">None / Unknown</option>
                        <option value="onsite">On-site</option>
                        <option value="carry_in">Carry-in</option>
                        <option value="mail_in">Mail-in</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="item_warranty_start_date" class="form-label">Warranty Start</label>
                    <input type="date" id="item_warranty_start_date" class="form-control">
                </div>

                <div class="col-md-2">
                    <label for="item_warranty_expiry_date" class="form-label">Warranty Expiry</label>
                    <input type="date" id="item_warranty_expiry_date" class="form-control">
                </div>

                <div class="col-md-2">
                    <label for="item_warranty_provider" class="form-label">Warranty Provider</label>
                    <input type="text" id="item_warranty_provider" class="form-control" placeholder="Dell India...">
                </div>

                <div class="col-md-2">
                    <label for="item_warranty_ref_number" class="form-label">Warranty Ref No.</label>
                    <input type="text" id="item_warranty_ref_number" class="form-control" placeholder="WRN-...">
                </div>

                <div class="col-md-6">
                    <label for="item_existing_issues" class="form-label">Existing Issues</label>
                    <textarea id="item_existing_issues" class="form-control" rows="2" placeholder="Observed issues during audit..."></textarea>
                </div>

                <div class="col-md-6">
                    <label for="item_description" class="form-label">Description / Software</label>
                    <textarea id="item_description" class="form-control" rows="2" placeholder="Additional item description or installed software..."></textarea>
                </div>

                <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">
                    <div>
                        @if ($activeAudit)
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="sync_to_audit" checked>
                                <label class="form-check-label fw-semibold" for="sync_to_audit">
                                    Save &amp; include in Audit #{{ $activeAudit->id }} and Quotation both
                                </label>
                            </div>
                        @endif
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light" id="cancel-product-edit-btn-footer">
                            Cancel
                        </button>
                        <button type="button" class="btn btn-success" id="add-product-btn">
                            <i class="mdi mdi-content-save me-1"></i>
                            <span id="add-product-btn-text">
                                {{ $activeAudit ? 'Save to Audit & Quotation' : 'Add to Quotation' }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         CARD 4: AMC Plan Details
    ═══════════════════════════════════════════════════════════ --}}
    <div class="card mt-3">
        <div class="card-header border-bottom-dashed">
            <h5 class="card-title mb-0">AMC Plan Details (Optional)</h5>
        </div>
        <div class="card-body">
            <div class="row g-3 pb-2">
                <div class="col-md-4">
                    <label for="amc_plan_id" class="form-label">Select AMC Plan</label>
                    <select name="amc_plan_id" id="amc_plan_id" class="form-select">
                        <option value="">-- Select Plan --</option>
                        @foreach ($amcPlans as $plan)
                            <option value="{{ $plan->id }}"
                                data-cost="{{ $plan->total_cost }}"
                                data-duration="{{ $plan->duration }}"
                                {{ (string) $activeAmcPlanId === (string) $plan->id ? 'selected' : '' }}>
                                {{ $plan->plan_name }} (₹{{ number_format($plan->total_cost, 2) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label for="plan_duration" class="form-label">Plan Duration (Months)</label>
                    <input type="number" name="plan_duration" id="plan_duration" class="form-control"
                        value="{{ $activePlanDuration }}" placeholder="Auto-filled">
                </div>

                <div class="col-md-4">
                    <label for="plan_start_date" class="form-label">Preferred Start Date</label>
                    <input type="date" name="plan_start_date" id="plan_start_date" class="form-control"
                        value="{{ $activePlanStart }}">
                </div>

                <div class="col-md-4">
                    <label for="total_amount" class="form-label">AMC Plan Amount (₹)</label>
                    <input type="number" name="total_amount" id="total_amount" class="form-control" step="0.01"
                        value="{{ $activeAmcTotal }}" placeholder="Auto-filled">
                </div>

                <div class="col-md-4">
                    <label for="priority_level" class="form-label">Priority Level</label>
                    <select name="priority_level" id="priority_level" class="form-select">
                        <option value="">-- Select --</option>
                        <option value="High" {{ strtolower((string) $activePriority) === 'high' ? 'selected' : '' }}>High</option>
                        <option value="Medium" {{ strtolower((string) $activePriority) === 'medium' ? 'selected' : '' }}>Medium</option>
                        <option value="Low" {{ strtolower((string) $activePriority) === 'low' ? 'selected' : '' }}>Low</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label for="additional_notes" class="form-label">Additional Notes</label>
                    <input type="text" name="additional_notes" id="additional_notes" class="form-control"
                        value="{{ $activeAmcNotes }}" placeholder="Enter Additional Notes">
                </div>

                <div class="col-12 mt-3">
                    <button type="submit" class="btn btn-primary" id="submit-quotation-btn">
                        <i class="mdi mdi-content-save me-1"></i>
                        {{ $isEdit ? 'Update Quotation' : 'Save Quotation' }}
                    </button>
                    <a href="{{ route('quotation.index') }}" class="btn btn-secondary ms-2">
                        <i class="mdi mdi-cancel me-1"></i> Cancel
                    </a>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
    $(document).ready(function() {
        let products = @json($initialProducts);
        let editingIndex = null;
        let currentItemsGrandTotal = 0;
        const IS_EDIT_MODE = @json($isEdit);
        const ACTIVE_AUDIT_ID = @json($activeAudit?->id);
        const AUDIT_STORE_URL = @json($activeAudit ? route('audit.device.store', $activeAudit->id) : null);
        const AUDIT_UPDATE_BASE = @json($activeAudit ? url('demo/crm/audits/' . $activeAudit->id . '/devices') : null);
        const CSRF_TOKEN = '{{ csrf_token() }}';

        function updateSaveProductButtonLabel() {
            const syncAudit = ACTIVE_AUDIT_ID && $('#sync_to_audit').is(':checked');
            if (editingIndex !== null) {
                $('#add-product-btn-text').text(syncAudit ? 'Update in Audit & Quotation' : 'Update Item');
            } else {
                $('#add-product-btn-text').text(syncAudit ? 'Save to Audit & Quotation' : 'Add to Quotation');
            }
        }

        $('#sync_to_audit').on('change', updateSaveProductButtonLabel);

        function computeLineTotal(item) {
            const qty = Math.max(1, parseInt(item.quantity) || 1);
            const unitPrice = parseFloat(item.unit_price) || 0;
            const disc = parseFloat(item.discount_per_unit) || 0;
            const taxRate = parseFloat(item.tax_rate) || 0;
            const lineSub = Math.max(0, (unitPrice - disc) * qty);
            const lineTax = (lineSub * taxRate) / 100;
            return parseFloat((lineSub + lineTax).toFixed(2));
        }

        function updateEditorLineTotal() {
            const total = computeLineTotal({
                quantity: $('#item_quantity').val(),
                unit_price: $('#item_unit_price').val(),
                discount_per_unit: $('#item_discount_per_unit').val(),
                tax_rate: $('#item_tax_rate').val(),
            });
            $('#item_line_total').val(total.toFixed(2));
        }

        $('#item_quantity, #item_unit_price, #item_discount_per_unit, #item_tax_rate').on('input', updateEditorLineTotal);

        function escapeHtml(str) {
            return String(str ?? '').replace(/[&<>"']/g, function(m) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
            });
        }

        function warrantyBadge(status) {
            if (status === 'in_warranty') return '<span class="badge bg-success">In Warranty</span>';
            if (status === 'expired') return '<span class="badge bg-danger">Expired</span>';
            return '<span class="badge bg-secondary">Unknown</span>';
        }

        function updateSummary() {
            let subtotal = 0, discount = 0, tax = 0, total = 0;
            products.forEach(p => {
                const qty = Math.max(1, parseInt(p.quantity) || 1);
                const price = parseFloat(p.unit_price) || 0;
                const disc = parseFloat(p.discount_per_unit) || 0;
                const taxRate = parseFloat(p.tax_rate) || 0;
                const lineSub = Math.max(0, (price - disc) * qty);
                const lineTax = (lineSub * taxRate) / 100;

                subtotal += price * qty;
                discount += disc * qty;
                tax += lineTax;
                total += parseFloat(p.line_total ?? (lineSub + lineTax)) || 0;
            });

            currentItemsGrandTotal = total;

            $('#summary-subtotal').text('₹' + subtotal.toFixed(2));
            $('#summary-discount').text('- ₹' + discount.toFixed(2));
            $('#summary-tax').text('₹' + tax.toFixed(2));
            $('#summary-total').text('₹' + total.toFixed(2));
            $('#products-count-badge').text(products.length);
            syncAmcTotalWithItems(false);
        }

        function renderProductTable() {
            const tbody = $('#products-table-body');
            tbody.empty();

            if (products.length === 0) {
                $('#products-summary-row').hide();
                tbody.append(`
                    <tr>
                        <td colspan="11" class="text-center text-muted py-4">
                            No products or devices added yet. Click <strong>"+ Add Product / Device"</strong> above to add one.
                        </td>
                    </tr>
                `);
                updateSummary();
                return;
            }

            $('#products-summary-row').show();

            products.forEach((product, index) => {
                product.line_total = computeLineTotal(product);
                const brandModel = [product.brand, product.model_no].filter(Boolean).join(' / ');
                const serialOs = [
                    product.serial_number ? 'SN: ' + escapeHtml(product.serial_number) : '',
                    product.os_version ? 'OS: ' + escapeHtml(product.os_version) : ''
                ].filter(Boolean).join('<br>') || '<span class="text-muted">—</span>';

                const row = `
                    <tr>
                        <td>${index + 1}</td>
                        <td>
                            <strong>${escapeHtml(product.name)}</strong>
                            ${product.audit_device_id ? '<span class="badge bg-info-subtle text-info ms-1">Audit #' + escapeHtml(product.audit_device_id) + '</span>' : ''}
                            ${brandModel ? `<br><small class="text-muted">${escapeHtml(brandModel)}</small>` : ''}
                            ${product.existing_issues ? `<br><small class="text-danger">${escapeHtml(product.existing_issues)}</small>` : ''}
                        </td>
                        <td><span class="badge bg-secondary">${escapeHtml(product.type || product.device_type || '-')}</span></td>
                        <td><small>${serialOs}</small></td>
                        <td>${warrantyBadge(product.warranty_status)}</td>
                        <td>
                            <input type="number" class="form-control form-control-sm inline-calc" data-index="${index}" data-field="unit_price" min="0" step="0.01" value="${parseFloat(product.unit_price || 0)}">
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm inline-calc" data-index="${index}" data-field="quantity" min="1" value="${parseInt(product.quantity || 1)}">
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm inline-calc" data-index="${index}" data-field="discount_per_unit" min="0" step="0.01" value="${parseFloat(product.discount_per_unit || 0)}">
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm inline-calc" data-index="${index}" data-field="tax_rate" min="0" step="0.01" value="${parseFloat(product.tax_rate || 0)}">
                        </td>
                        <td class="fw-semibold" id="row-line-total-${index}">₹${parseFloat(product.line_total || 0).toFixed(2)}</td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-icon btn-sm bg-warning-subtle edit-product-temp me-1" data-index="${index}" title="Edit Details">
                                <i class="mdi mdi-pencil fs-14 text-warning"></i>
                            </button>
                            <button type="button" class="btn btn-icon btn-sm bg-danger-subtle delete-product-temp" data-index="${index}" title="Remove">
                                <i class="mdi mdi-delete fs-14 text-danger"></i>
                            </button>
                        </td>
                    </tr>
                `;
                tbody.append(row);
            });

            updateSummary();
        }

        // Inline price/qty/discount/tax updates directly inside the table
        $(document).on('input', '.inline-calc', function() {
            const idx = $(this).data('index');
            const field = $(this).data('field');
            if (!products[idx]) return;

            products[idx][field] = field === 'quantity'
                ? Math.max(1, parseInt($(this).val()) || 1)
                : Math.max(0, parseFloat($(this).val()) || 0);

            products[idx].line_total = computeLineTotal(products[idx]);
            $('#row-line-total-' + idx).text('₹' + products[idx].line_total.toFixed(2));
            updateSummary();
            syncAmcTotalWithItems(true);
        });

        function clearProductEditor() {
            editingIndex = null;
            $('#item_audit_device_id').val('');
            $('#item_name').val('');
            $('#item_type').val('');
            $('#item_brand').val('');
            $('#item_model_no').val('');
            $('#item_serial_number').val('');
            $('#item_os_version').val('');
            $('#item_purchase_date').val('');
            $('#item_sku').val('');
            $('#item_hsn').val('');
            $('#item_amc_category').val('');
            $('#item_quantity').val(1);
            $('#item_unit_price').val(0);
            $('#item_discount_per_unit').val(0);
            $('#item_tax_rate').val(0);
            $('#item_line_total').val('0.00');
            $('#item_warranty_status').val('unknown');
            $('#item_warranty_type').val('none');
            $('#item_warranty_start_date').val('');
            $('#item_warranty_expiry_date').val('');
            $('#item_warranty_provider').val('');
            $('#item_warranty_ref_number').val('');
            $('#item_existing_issues').val('');
            $('#item_description').val('');
            $('#product-editor-title').text('Add Product / Device');
            updateSaveProductButtonLabel();
        }

        function closeProductEditor() {
            clearProductEditor();
            $('#product-editor-card').slideUp(150);
        }

        $('#open-product-editor-btn').on('click', function() {
            clearProductEditor();
            $('#product-editor-card').slideDown(150, function() {
                this.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
            $('#item_name').focus();
        });

        function normalizeAuditDeviceType(rawType) {
            const allowed = ['PC', 'Laptop', 'Server', 'Printer', 'Other'];
            const match = allowed.find(t => t.toLowerCase() === String(rawType || '').trim().toLowerCase());
            return match || 'Other';
        }

        function saveDeviceToAudit(item) {
            const isUpdate = Boolean(item.audit_device_id);
            const url = isUpdate
                ? (AUDIT_UPDATE_BASE + '/' + item.audit_device_id)
                : AUDIT_STORE_URL;

            const fd = new FormData();
            if (isUpdate) {
                fd.append('_method', 'PUT');
            }
            fd.append('device_type', normalizeAuditDeviceType(item.device_type || item.type));
            fd.append('brand', item.brand || 'N/A');
            fd.append('model', item.model_no || item.name);
            fd.append('serial_number', item.serial_number || '');
            fd.append('os_version', item.os_version || '');
            fd.append('purchase_date', item.purchase_date || '');
            fd.append('existing_issues', item.existing_issues || '');
            fd.append('physical_condition', 'good');
            fd.append('installed_software', item.description || '');
            fd.append('amc_suggested_price', item.unit_price || 0);
            fd.append('warranty_status', item.warranty_status || 'unknown');
            fd.append('warranty_type', item.warranty_type || 'none');
            fd.append('warranty_start_date', item.warranty_start_date || '');
            fd.append('warranty_expiry_date', item.warranty_expiry_date || '');
            fd.append('warranty_provider', item.warranty_provider || '');
            fd.append('warranty_ref_number', item.warranty_ref_number || '');

            return fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'Accept': 'application/json',
                },
                body: fd
            }).then(async res => {
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw data;
                }
                return data;
            });
        }

        function readProductEditor() {
            const typeVal = $('#item_type').val().trim();
            const item = {
                audit_device_id: $('#item_audit_device_id').val() || null,
                name: $('#item_name').val().trim(),
                type: typeVal,
                device_type: typeVal,
                brand: $('#item_brand').val().trim(),
                model_no: $('#item_model_no').val().trim(),
                serial_number: $('#item_serial_number').val().trim(),
                os_version: $('#item_os_version').val().trim(),
                purchase_date: $('#item_purchase_date').val(),
                sku: $('#item_sku').val().trim(),
                hsn: $('#item_hsn').val().trim(),
                amc_category: $('#item_amc_category').val().trim(),
                quantity: Math.max(1, parseInt($('#item_quantity').val()) || 0),
                unit_price: Math.max(0, parseFloat($('#item_unit_price').val()) || 0),
                discount_per_unit: Math.max(0, parseFloat($('#item_discount_per_unit').val()) || 0),
                tax_rate: Math.max(0, parseFloat($('#item_tax_rate').val()) || 0),
                warranty_status: $('#item_warranty_status').val() || 'unknown',
                warranty_type: $('#item_warranty_type').val() || 'none',
                warranty_start_date: $('#item_warranty_start_date').val(),
                warranty_expiry_date: $('#item_warranty_expiry_date').val(),
                warranty_provider: $('#item_warranty_provider').val().trim(),
                warranty_ref_number: $('#item_warranty_ref_number').val().trim(),
                existing_issues: $('#item_existing_issues').val().trim(),
                description: $('#item_description').val().trim(),
            };
            item.line_total = computeLineTotal(item);
            return item;
        }

        $('#add-product-btn').on('click', function() {
            const item = readProductEditor();
            if (!item.name || item.quantity <= 0) {
                alert('Please enter Product / Device Name and a valid Quantity.');
                return;
            }

            const shouldSyncAudit = ACTIVE_AUDIT_ID && $('#sync_to_audit').is(':checked');
            if (!shouldSyncAudit) {
                if (editingIndex !== null) {
                    products[editingIndex] = item;
                } else {
                    products.push(item);
                }
                renderProductTable();
                syncAmcTotalWithItems(true);
                closeProductEditor();
                return;
            }

            const btn = $(this);
            btn.prop('disabled', true);

            saveDeviceToAudit(item)
                .then(res => {
                    if (res.device && res.device.id) {
                        item.audit_device_id = res.device.id;
                    }
                    if (editingIndex !== null) {
                        products[editingIndex] = item;
                    } else {
                        products.push(item);
                    }
                    renderProductTable();
                    closeProductEditor();
                })
                .catch(err => {
                    if (err && err.errors) {
                        alert(Object.values(err.errors).flat().join('\n'));
                    } else {
                        alert(err?.message || 'Error saving device to audit.');
                    }
                })
                .finally(() => {
                    btn.prop('disabled', false);
                });
        });

        $(document).on('click', '.edit-product-temp', function() {
            const idx = $(this).data('index');
            const p = products[idx];
            if (!p) return;

            editingIndex = idx;
            $('#item_audit_device_id').val(p.audit_device_id || '');
            $('#item_name').val(p.name || '');
            $('#item_type').val(p.type || p.device_type || '');
            $('#item_brand').val(p.brand || '');
            $('#item_model_no').val(p.model_no || '');
            $('#item_serial_number').val(p.serial_number || '');
            $('#item_os_version').val(p.os_version || '');
            $('#item_purchase_date').val(p.purchase_date || '');
            $('#item_sku').val(p.sku || '');
            $('#item_hsn').val(p.hsn || '');
            $('#item_amc_category').val(p.amc_category || '');
            $('#item_quantity').val(p.quantity || 1);
            $('#item_unit_price').val(p.unit_price || 0);
            $('#item_discount_per_unit').val(p.discount_per_unit || 0);
            $('#item_tax_rate').val(p.tax_rate || 0);
            $('#item_warranty_status').val(p.warranty_status || 'unknown');
            $('#item_warranty_type').val(p.warranty_type || 'none');
            $('#item_warranty_start_date').val(p.warranty_start_date || '');
            $('#item_warranty_expiry_date').val(p.warranty_expiry_date || '');
            $('#item_warranty_provider').val(p.warranty_provider || '');
            $('#item_warranty_ref_number').val(p.warranty_ref_number || '');
            $('#item_existing_issues').val(p.existing_issues || '');
            $('#item_description').val(p.description || '');
            updateEditorLineTotal();

            $('#product-editor-title').text('Edit Product / Device #' + (idx + 1));
            updateSaveProductButtonLabel();
            $('#product-editor-card').slideDown(150, function() {
                this.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });

        $('#cancel-product-edit-btn, #cancel-product-edit-btn-footer').on('click', closeProductEditor);

        $(document).on('click', '.delete-product-temp', function() {
            const idx = $(this).data('index');
            products.splice(idx, 1);
            if (editingIndex === idx) {
                clearProductEditor();
            } else if (editingIndex !== null && editingIndex > idx) {
                editingIndex -= 1;
            }
            renderProductTable();
            syncAmcTotalWithItems(true);
        });

        // Compute AMC Plan Amount = selected AMC Plan base cost + Items Grand Total
        function syncAmcTotalWithItems(forceOverwrite) {
            const selectedOption = $('#amc_plan_id').find('option:selected');
            const planCost = parseFloat(selectedOption.data('cost')) || 0;
            const existingVal = $('#total_amount').val();
            const isZeroOrEmpty = existingVal === '' || parseFloat(existingVal) === 0;

            if (forceOverwrite || !IS_EDIT_MODE || isZeroOrEmpty) {
                $('#total_amount').val((planCost + currentItemsGrandTotal).toFixed(2));
            }
        }

        // Auto-fill duration & cost when AMC plan changes
        function syncAmcPlanFields(overwriteExisting) {
            const selectedOption = $('#amc_plan_id').find('option:selected');
            const duration = selectedOption.data('duration');

            syncAmcTotalWithItems(overwriteExisting);
            if (overwriteExisting || !$('#plan_duration').val()) {
                $('#plan_duration').val(duration !== undefined ? duration : '');
            }
        }

        $('#amc_plan_id').on('change', function() {
            syncAmcPlanFields(true);
        });

        // Initial render on page load (handles Audit pre-fill & Edit pre-fill)
        renderProductTable();
        if ($('#amc_plan_id').val()) {
            syncAmcPlanFields(false);
        }

        // Submit Create / Update via AJAX
        $('#quotationForm').on('submit', function(e) {
            e.preventDefault();

            if (products.length === 0) {
                alert('Please add at least one product or device to the quotation.');
                return;
            }

            const form = $(this);
            const formData = new FormData(this);
            formData.append('products', JSON.stringify(products));

            const submitBtn = $('#submit-quotation-btn');
            submitBtn.prop('disabled', true);

            $.ajax({
                url: form.attr('action'),
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (response.success) {
                        window.location.href = "{{ route('quotation.index') }}";
                    } else {
                        submitBtn.prop('disabled', false);
                        alert(response.message || 'Unable to save quotation.');
                    }
                },
                error: function(xhr) {
                    submitBtn.prop('disabled', false);
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        const msgs = Object.values(xhr.responseJSON.errors).flat().join('\n');
                        alert(msgs);
                    } else {
                        alert(xhr.responseJSON?.error || xhr.responseJSON?.message || 'An error occurred. Please try again.');
                    }
                }
            });
        });
    });
</script>
