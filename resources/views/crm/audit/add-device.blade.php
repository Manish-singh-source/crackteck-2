@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">

        <div class="py-3 d-flex align-items-center justify-content-between">
            <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('crm/index') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('audit.index') }}">Audits</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('audit.view', $audit->id) }}">Audit #{{ $audit->id }}</a></li>
                    <li class="breadcrumb-item active">Manage Devices</li>
                </ol>
            </nav>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('audit.downloadPdf', $audit->id) }}" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-file-pdf me-1"></i> Download PDF
                </a>
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#importExcelModalAdd">
                    <i class="fas fa-file-excel me-1"></i> Import Excel
                </button>
                <a href="{{ route('audit.view', $audit->id) }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i> Back to Report
                </a>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if(session('import_errors'))
            <div class="alert alert-danger alert-dismissible fade show">
                <strong>Excel Import Issues:</strong>
                <ul class="mb-0 mt-1">@foreach(session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        {{-- Client info banner --}}
        <div class="alert alert-info d-flex align-items-center gap-3 mb-3">
            <i class="fas fa-info-circle fs-5"></i>
            <div>
                <strong>Client:</strong> {{ $audit->lead->customer->first_name ?? '' }} {{ $audit->lead->customer->last_name ?? '' }}
                &nbsp;|&nbsp; <strong>Lead:</strong> {{ $audit->lead->lead_number ?? '' }}
                &nbsp;|&nbsp; <strong>Requirement:</strong> {{ strtoupper($audit->lead->requirement_type ?? '') }}
                &nbsp;|&nbsp; <strong>Devices in audit:</strong> <span id="device_count_badge" class="badge bg-primary">{{ $audit->devices->count() }}</span>
            </div>
        </div>

        {{-- ═══════════════════════════════════════════════════════════
             SECTION A: Products from Lead Inquiry (pre-suggested)
        ═══════════════════════════════════════════════════════════ --}}
        @if(count($leadProducts) > 0)
        <div class="card border-warning mb-3">
            <div class="card-header bg-warning bg-opacity-10 border-bottom-dashed d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="card-title mb-0 text-warning-emphasis">
                        <i class="fas fa-star me-2"></i>Products from Lead Inquiry
                    </h5>
                    <small class="text-muted">Client mentioned these when raising the lead. Click "Import" to add to audit with pre-filled data.</small>
                </div>
                <span class="badge bg-warning text-dark">{{ count($leadProducts) }} items</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Product Name</th>
                                <th>Brand</th>
                                <th>Model Number</th>
                                <th>Purchase Date</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($leadProducts as $i => $lp)
                            @php
                                $alreadyAdded = in_array(strtolower(trim($lp['model_number'] ?? '')), $addedModels)
                                             || in_array(strtolower(trim($lp['product_name'] ?? '')), $addedModels);
                                $typeMap = ['1' => 'PC', '2' => 'Laptop', '3' => 'Server', '4' => 'Printer'];
                                $deviceType = $typeMap[$lp['product_type'] ?? ''] ?? 'PC';
                            @endphp
                            <tr id="lead_row_{{ $i }}">
                                <td>{{ $i + 1 }}</td>
                                <td><strong>{{ $lp['product_name'] ?? '—' }}</strong></td>
                                <td>{{ $lp['brand_name'] ?? '—' }}</td>
                                <td><code>{{ $lp['model_number'] ?? '—' }}</code></td>
                                <td>{{ !empty($lp['purchase_date']) ? \Carbon\Carbon::parse($lp['purchase_date'])->format('d M Y') : '—' }}</td>
                                <td>
                                    @if($alreadyAdded)
                                        <span class="badge bg-success">Already Added</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Pending Import</span>
                                    @endif
                                </td>
                                <td>
                                    @if(!$alreadyAdded)
                                    <button type="button" class="btn btn-sm btn-outline-warning btn-import-lead"
                                        data-name="{{ $lp['product_name'] ?? '' }}"
                                        data-brand="{{ $lp['brand_name'] ?? '' }}"
                                        data-model="{{ $lp['model_number'] ?? '' }}"
                                        data-type="{{ $deviceType }}"
                                        data-purchase="{{ $lp['purchase_date'] ?? '' }}"
                                        data-idx="{{ $i }}">
                                        <i class="fas fa-download me-1"></i> Import
                                    </button>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif

        {{-- ═══════════════════════════════════════════════════════════
             SECTION B: Existing Audit Devices (editable)
        ═══════════════════════════════════════════════════════════ --}}
        <div class="card mb-3">
            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="fas fa-laptop me-2 text-primary"></i>Devices in This Audit
                    <span id="device_count_badge2" class="badge bg-secondary ms-2">{{ $audit->devices->count() }}</span>
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0" id="existing_devices_table">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Type</th>
                                <th>Brand / Model</th>
                                <th>Serial No</th>
                                <th>Warranty</th>
                                <th>AMC Price</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="existing_devices_body">
                            @forelse($audit->devices as $i => $device)
                            <tr id="device_row_{{ $device->id }}">
                                <td>{{ $i + 1 }}</td>
                                <td><span class="badge bg-secondary">{{ $device->device_type }}</span></td>
                                <td><strong>{{ $device->brand }}</strong><br><small class="text-muted">{{ $device->model }}</small></td>
                                <td><code>{{ $device->serial_number ?? '—' }}</code></td>
                                <td>
                                    @if($device->warranty_status === 'in_warranty')
                                        <span class="badge bg-success">In Warranty</span>
                                    @elseif($device->warranty_status === 'expired')
                                        <span class="badge bg-danger">Expired</span>
                                    @else
                                        <span class="badge bg-secondary">Unknown</span>
                                    @endif
                                </td>
                                <td>{{ $device->amc_suggested_price ? '₹'.number_format($device->amc_suggested_price,0) : '—' }}</td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-primary btn-edit-device"
                                        data-id="{{ $device->id }}"
                                        data-device_type="{{ $device->device_type }}"
                                        data-brand="{{ $device->brand }}"
                                        data-model="{{ $device->model }}"
                                        data-serial_number="{{ $device->serial_number }}"
                                        data-os_version="{{ $device->os_version }}"
                                        data-purchase_date="{{ $device->purchase_date }}"
                                        data-physical_condition="{{ $device->physical_condition }}"
                                        data-existing_issues="{{ $device->existing_issues }}"
                                        data-installed_software="{{ $device->installed_software }}"
                                        data-amc_suggested_price="{{ $device->amc_suggested_price }}"
                                        data-warranty_status="{{ $device->warranty_status }}"
                                        data-warranty_type="{{ $device->warranty_type }}"
                                        data-warranty_start_date="{{ $device->warranty_start_date }}"
                                        data-warranty_expiry_date="{{ $device->warranty_expiry_date }}"
                                        data-warranty_provider="{{ $device->warranty_provider }}"
                                        data-warranty_ref_number="{{ $device->warranty_ref_number }}">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-delete-device"
                                        data-id="{{ $device->id }}">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                            @empty
                            <tr id="no_devices_row">
                                <td colspan="7" class="text-center text-muted py-3">No devices added yet.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ═══════════════════════════════════════════════════════════
             SECTION C: Add New / Edit Device Form
        ═══════════════════════════════════════════════════════════ --}}
        <div class="card" id="device_form_card">
            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0" id="form_title">
                    <i class="fas fa-plus-circle me-2 text-success"></i>Add New Device
                </h5>
                <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="btn_cancel_edit" onclick="resetForm()">
                    Cancel Edit
                </button>
            </div>
            <div class="card-body">
                <form id="device_form" action="{{ route('audit.device.store', $audit->id) }}" method="POST">
                    @csrf
                    <input type="hidden" name="_method" id="form_method" value="POST">
                    <input type="hidden" id="edit_device_id" value="">

                    {{-- Basic Info --}}
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Device Type <span class="text-danger">*</span></label>
                            <select name="device_type" id="f_device_type" class="form-select" required>
                                <option value="">— Select —</option>
                                @foreach(['PC','Laptop','Server','Printer','Other'] as $t)
                                    <option value="{{ $t }}">{{ $t }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Brand <span class="text-danger">*</span></label>
                            <input type="text" name="brand" id="f_brand" class="form-control" placeholder="Dell, HP, Lenovo..." required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Model <span class="text-danger">*</span></label>
                            <input type="text" name="model" id="f_model" class="form-control" placeholder="OptiPlex 7090..." required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Serial Number</label>
                            <input type="text" name="serial_number" id="f_serial_number" class="form-control" placeholder="Device serial no">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">OS / Version</label>
                            <input type="text" name="os_version" id="f_os_version" class="form-control" placeholder="Windows 11 Pro">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Purchase Date</label>
                            <input type="date" name="purchase_date" id="f_purchase_date" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Physical Condition</label>
                            <select name="physical_condition" id="f_physical_condition" class="form-select">
                                <option value="">— Select —</option>
                                <option value="good">Good</option>
                                <option value="average">Average</option>
                                <option value="poor">Poor</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Suggested AMC Price (₹)</label>
                            <input type="number" name="amc_suggested_price" id="f_amc_suggested_price" class="form-control" placeholder="e.g. 2500">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Existing Issues</label>
                            <textarea name="existing_issues" id="f_existing_issues" class="form-control" rows="2" placeholder="Slow boot, fan noise..."></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Installed Software</label>
                            <textarea name="installed_software" id="f_installed_software" class="form-control" rows="2" placeholder="MS Office, Tally..."></textarea>
                        </div>
                    </div>

                    <hr class="my-3">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <h6 class="text-muted mb-0"><i class="fas fa-shield-alt me-1"></i>Manufacturer Warranty</h6>
                        <small class="text-muted">Fill all details even if warranty is expired — helps with AMC pricing and alerts.</small>
                    </div>

                    <div class="row g-3">
                        {{-- Status selector --}}
                        <div class="col-md-3">
                            <label class="form-label">Warranty Status</label>
                            <select name="warranty_status" id="f_warranty_status" class="form-select" onchange="onWarrantyStatusChange(this.value)">
                                <option value="unknown">Unknown / Not Checked</option>
                                <option value="in_warranty">✅ Active (In Warranty)</option>
                                <option value="expired">❌ Expired</option>
                            </select>
                        </div>

                        {{-- Warranty detail fields — always visible, just labelled contextually --}}
                        <div class="col-md-3" id="warranty_type_col">
                            <label class="form-label">Warranty Type <span id="warranty_type_hint" class="text-muted small">(what it was/is)</span></label>
                            <select name="warranty_type" id="f_warranty_type" class="form-select">
                                <option value="none">— Not Known —</option>
                                <option value="onsite">On-site (engineer visits)</option>
                                <option value="carry_in">Carry-in (bring to service center)</option>
                                <option value="mail_in">Mail-in (courier)</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label" id="lbl_warranty_start">Warranty Start Date</label>
                            <input type="date" name="warranty_start_date" id="f_warranty_start_date" class="form-control">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label" id="lbl_warranty_expiry">
                                Warranty Expiry Date
                                <span id="warranty_expiry_hint" class="text-danger small d-none">(expired)</span>
                            </label>
                            <input type="date" name="warranty_expiry_date" id="f_warranty_expiry_date" class="form-control">
                        </div>

                        <div class="col-md-4" id="warranty_detail_cols">
                            <label class="form-label">Warranty Provider</label>
                            <input type="text" name="warranty_provider" id="f_warranty_provider" class="form-control" placeholder="Dell India, HP Care, Lenovo...">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Warranty Ref / Tag No</label>
                            <input type="text" name="warranty_ref_number" id="f_warranty_ref_number" class="form-control" placeholder="WRN-DELL-001...">
                        </div>

                        {{-- Unknown hint --}}
                        <div class="col-12" id="warranty_unknown_hint" style="display:none">
                            <div class="alert alert-warning py-2 mb-0">
                                <i class="fas fa-info-circle me-1"></i>
                                Select <strong>Active</strong> or <strong>Expired</strong> to enter warranty details. If you don't know, leave as "Unknown" and fill in what you can.
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 d-flex gap-2">
                        <button type="submit" class="btn btn-success" id="form_submit_btn">
                            <i class="fas fa-save me-1"></i> Save Device
                        </button>
                        <button type="button" class="btn btn-secondary d-none" id="btn_cancel_edit2" onclick="resetForm()">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>

{{-- Import Devices Excel Modal --}}
<div class="modal fade" id="importExcelModalAdd" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="{{ route('audit.device.import-excel', $audit->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-header px-4 py-3 border-bottom">
                    <h5 class="modal-title fw-semibold">
                        <i class="fas fa-file-excel text-success me-2"></i>Import Audit Devices from Excel
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="p-3 rounded bg-light border d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <div class="fw-semibold small text-dark">Sample Excel Template</div>
                            <div class="text-muted small">Use our template with the exact column headers.</div>
                        </div>
                        <a href="{{ route('audit.device.sample-excel') }}" class="btn btn-outline-success btn-sm">
                            <i class="fas fa-download me-1"></i> Download Sample Excel
                        </a>
                    </div>
                    <div>
                        <label for="audit_excel_file_add" class="form-label fw-semibold">Select Excel / CSV File <span class="text-danger">*</span></label>
                        <input type="file" name="excel_file" id="audit_excel_file_add" class="form-control" accept=".xlsx,.csv" required>
                        <div class="form-text mt-2">
                            Supported formats: <code>.xlsx</code>, <code>.csv</code> (max 5 MB). Required columns: <strong>Brand</strong>, <strong>Model</strong>.
                        </div>
                    </div>
                </div>
                <div class="modal-footer px-4 py-3 border-top bg-light">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-upload me-1"></i> Upload &amp; Import Devices
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Device Modal (data loaded via JS) --}}
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:9999">
    <div id="toast_msg" class="toast align-items-center border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body" id="toast_body">Saved.</div>
            <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
const AUDIT_ID = {{ $audit->id }};
const STORE_URL = '{{ route('audit.device.store', $audit->id) }}';
const UPDATE_BASE = '{{ url('demo/crm/audits/' . $audit->id . '/devices') }}';
const DELETE_BASE = '{{ url('demo/crm/audits/' . $audit->id . '/devices') }}';
const CSRF = '{{ csrf_token() }}';

let editingId = null;

// ── Toast helper ───────────────────────────────────────────────────────────
function showToast(msg, success = true) {
    const t = document.getElementById('toast_msg');
    t.classList.remove('text-bg-success', 'text-bg-danger');
    t.classList.add(success ? 'text-bg-success' : 'text-bg-danger');
    document.getElementById('toast_body').textContent = msg;
    new bootstrap.Toast(t, {delay: 2500}).show();
}

// ── Warranty status change ──────────────────────────────────────────────────
function onWarrantyStatusChange(val) {
    const expiryHint = document.getElementById('warranty_expiry_hint');
    const unknownHint = document.getElementById('warranty_unknown_hint');
    if (val === 'expired') {
        expiryHint.classList.remove('d-none');
        unknownHint.style.display = 'none';
    } else if (val === 'unknown') {
        expiryHint.classList.add('d-none');
        unknownHint.style.display = 'block';
    } else {
        expiryHint.classList.add('d-none');
        unknownHint.style.display = 'none';
    }
}

// ── Reset form to Add mode ─────────────────────────────────────────────────
function resetForm() {
    editingId = null;
    document.getElementById('device_form').reset();
    document.getElementById('form_method').value = 'POST';
    document.getElementById('device_form').action = STORE_URL;
    document.getElementById('form_title').innerHTML = '<i class="fas fa-plus-circle me-2 text-success"></i>Add New Device';
    document.getElementById('form_submit_btn').innerHTML = '<i class="fas fa-save me-1"></i> Save Device';
    document.getElementById('btn_cancel_edit').classList.add('d-none');
    document.getElementById('btn_cancel_edit2').classList.add('d-none');
    document.getElementById('f_warranty_status').value = 'unknown';
    onWarrantyStatusChange('unknown');
}

// ── Import from lead suggestion ─────────────────────────────────────────────
document.querySelectorAll('.btn-import-lead').forEach(btn => {
    btn.addEventListener('click', function() {
        resetForm();
        setField('f_device_type', this.dataset.type);
        setField('f_brand', this.dataset.brand);
        setField('f_model', this.dataset.name); // product_name as model
        setField('f_purchase_date', this.dataset.purchase);
        document.getElementById('device_form_card').scrollIntoView({behavior: 'smooth', block: 'start'});
        document.getElementById('form_title').innerHTML = '<i class="fas fa-download me-2 text-warning"></i>Importing from Lead — Fill Remaining Details';
        this.disabled = true;
        this.textContent = 'Filling form...';
    });
});

// ── Edit existing device ────────────────────────────────────────────────────
document.addEventListener('click', function(e) {
    if (!e.target.closest('.btn-edit-device')) return;
    const btn = e.target.closest('.btn-edit-device');
    const id = btn.dataset.id;
    editingId = id;

    // Fill form
    setField('f_device_type', btn.dataset.device_type);
    setField('f_brand', btn.dataset.brand);
    setField('f_model', btn.dataset.model);
    setField('f_serial_number', btn.dataset.serial_number);
    setField('f_os_version', btn.dataset.os_version);
    setField('f_purchase_date', btn.dataset.purchase_date ? btn.dataset.purchase_date.substring(0,10) : '');
    setField('f_physical_condition', btn.dataset.physical_condition);
    setField('f_existing_issues', btn.dataset.existing_issues);
    setField('f_installed_software', btn.dataset.installed_software);
    setField('f_amc_suggested_price', btn.dataset.amc_suggested_price);
    setField('f_warranty_status', btn.dataset.warranty_status || 'unknown');
    setField('f_warranty_type', btn.dataset.warranty_type || 'none');
    setField('f_warranty_start_date', btn.dataset.warranty_start_date ? btn.dataset.warranty_start_date.substring(0,10) : '');
    setField('f_warranty_expiry_date', btn.dataset.warranty_expiry_date ? btn.dataset.warranty_expiry_date.substring(0,10) : '');
    setField('f_warranty_provider', btn.dataset.warranty_provider);
    setField('f_warranty_ref_number', btn.dataset.warranty_ref_number);
    onWarrantyStatusChange(btn.dataset.warranty_status || 'unknown');

    document.getElementById('form_method').value = 'PUT';
    document.getElementById('device_form').action = UPDATE_BASE + '/' + id;
    document.getElementById('form_title').innerHTML = '<i class="fas fa-edit me-2 text-primary"></i>Edit Device';
    document.getElementById('form_submit_btn').innerHTML = '<i class="fas fa-save me-1"></i> Update Device';
    document.getElementById('btn_cancel_edit').classList.remove('d-none');
    document.getElementById('btn_cancel_edit2').classList.remove('d-none');
    document.getElementById('device_form_card').scrollIntoView({behavior: 'smooth', block: 'start'});
});

// ── Delete device ───────────────────────────────────────────────────────────
document.addEventListener('click', function(e) {
    if (!e.target.closest('.btn-delete-device')) return;
    const btn = e.target.closest('.btn-delete-device');
    if (!confirm('Remove this device from the audit?')) return;
    const id = btn.dataset.id;
    fetch(DELETE_BASE + '/' + id, {
        method: 'DELETE',
        headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const row = document.getElementById('device_row_' + id);
            if (row) row.remove();
            updateCount(-1);
            showToast('Device removed.');
            if (document.querySelectorAll('#existing_devices_body tr').length === 0) {
                document.getElementById('existing_devices_body').innerHTML =
                    '<tr id="no_devices_row"><td colspan="7" class="text-center text-muted py-3">No devices added yet.</td></tr>';
            }
        }
    })
    .catch(() => showToast('Error removing device.', false));
});

// ── Form submit (Add or Update via fetch) ──────────────────────────────────
document.getElementById('device_form').addEventListener('submit', function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    // Laravel method spoofing: always POST, _method field carries PUT
    const url = this.action;

    fetch(url, {
        method: 'POST',
        headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'},
        body: fd
    })
    .then(r => {
        if (!r.ok) return r.json().then(d => { throw d; });
        return r.json();
    })
    .then(data => {
        if (data.success) {
            showToast(data.message || 'Saved!');
            setTimeout(() => location.reload(), 800);
        }
    })
    .catch(err => {
        if (err.errors) {
            const msgs = Object.values(err.errors).flat().join('\n');
            alert(msgs);
        } else {
            showToast('Error saving device.', false);
        }
    });
});

// ── Helpers ────────────────────────────────────────────────────────────────
function setField(id, val) {
    const el = document.getElementById(id);
    if (!el) return;
    el.value = val || '';
}
function updateCount(delta) {
    ['device_count_badge','device_count_badge2'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = Math.max(0, parseInt(el.textContent || 0) + delta);
    });
}
</script>
@endsection
