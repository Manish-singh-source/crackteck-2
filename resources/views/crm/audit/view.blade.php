@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">

        <div class="py-3 d-flex align-items-center justify-content-between">
            <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('crm/index') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('audit.index') }}">Audits</a></li>
                    <li class="breadcrumb-item active">Audit #{{ $audit->id }}</li>
                </ol>
            </nav>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('audit.downloadPdf', $audit->id) }}" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-file-pdf me-1"></i> Download PDF
                </a>
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                    <i class="fas fa-file-excel me-1"></i> Import Excel
                </button>
                <a href="{{ route('audit.device.add', $audit->id) }}" class="btn btn-primary btn-sm">
                    <i class="fas fa-plus me-1"></i> Add Device
                </a>
                @if($audit->status !== 'completed')
                <form action="{{ route('audit.submit', $audit->id) }}" method="POST" class="d-inline"
                    onsubmit="return confirm('Submit this audit report? This marks it as completed.')">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fas fa-check me-1"></i> Submit Report
                    </button>
                </form>
                @endif
                @if($audit->status === 'completed' && $audit->devices->count() > 0)
                <a href="{{ route('quotation.create') }}?audit_id={{ $audit->id }}" class="btn btn-warning btn-sm">
                    <i class="fas fa-file-invoice me-1"></i> Create Quotation
                </a>
                @endif
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show">
                <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('import_errors'))
            <div class="alert alert-danger alert-dismissible fade show">
                <strong>Excel Import Issues:</strong>
                <ul class="mb-0 mt-1">@foreach(session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- ── Audit Info ── --}}
        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header border-bottom-dashed">
                        <h5 class="card-title mb-0">Audit Details</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm table-borderless mb-0">
                            <tr>
                                <th width="40%">Lead</th>
                                <td>
                                    <a href="{{ route('leads.view', $audit->lead_id) }}">
                                        {{ $audit->lead->lead_number }}
                                    </a>
                                </td>
                            </tr>
                            <tr>
                                <th>Client</th>
                                <td>{{ $audit->lead->customer->first_name ?? '—' }} {{ $audit->lead->customer->last_name ?? '' }}</td>
                            </tr>
                            <tr>
                                <th>Field Executive</th>
                                <td>{{ $audit->fieldExecutive->first_name ?? '—' }} {{ $audit->fieldExecutive->last_name ?? '' }}</td>
                            </tr>
                            <tr>
                                <th>Assigned By</th>
                                <td>{{ $audit->assignedBy->first_name ?? '—' }} {{ $audit->assignedBy->last_name ?? '' }}</td>
                            </tr>
                            <tr>
                                <th>Scheduled Date</th>
                                <td>{{ $audit->scheduled_date ? \Carbon\Carbon::parse($audit->scheduled_date)->format('d M Y') : '—' }}</td>
                            </tr>
                            <tr>
                                <th>Location</th>
                                <td>{{ $audit->location ?? '—' }}</td>
                            </tr>
                            <tr>
                                <th>Client Contact</th>
                                <td>{{ $audit->client_contact ?? '—' }}</td>
                            </tr>
                            <tr>
                                <th>Status</th>
                                <td>
                                    @if($audit->status === 'completed')
                                        <span class="badge bg-success">Completed</span>
                                    @elseif($audit->status === 'in_progress')
                                        <span class="badge bg-info">In Progress</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    @endif
                                </td>
                            </tr>
                            @if($audit->submitted_at)
                            <tr>
                                <th>Submitted At</th>
                                <td>{{ \Carbon\Carbon::parse($audit->submitted_at)->format('d M Y, h:i A') }}</td>
                            </tr>
                            @endif
                            @if($audit->notes)
                            <tr>
                                <th>Notes</th>
                                <td>{{ $audit->notes }}</td>
                            </tr>
                            @endif
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header border-bottom-dashed">
                        <h5 class="card-title mb-0">Summary</h5>
                    </div>
                    <div class="card-body d-flex flex-wrap gap-3 align-items-start">
                        <div class="border rounded p-3 text-center" style="min-width:120px">
                            <div class="fs-2 fw-bold text-primary">{{ $audit->devices->count() }}</div>
                            <small class="text-muted">Total Devices</small>
                        </div>
                        <div class="border rounded p-3 text-center" style="min-width:120px">
                            <div class="fs-2 fw-bold text-danger">{{ $audit->devices->where('warranty_status','expired')->count() }}</div>
                            <small class="text-muted">Warranty Expired</small>
                        </div>
                        <div class="border rounded p-3 text-center" style="min-width:120px">
                            <div class="fs-2 fw-bold text-success">{{ $audit->devices->where('warranty_status','in_warranty')->count() }}</div>
                            <small class="text-muted">In Warranty</small>
                        </div>
                        <div class="border rounded p-3 text-center" style="min-width:120px">
                            <div class="fs-2 fw-bold text-warning">
                                ₹{{ number_format($audit->devices->sum('amc_suggested_price'), 0) }}
                            </div>
                            <small class="text-muted">Suggested AMC Value</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Device List (Audit Report) ── --}}
        <div class="card mt-2">
            <div class="card-header border-bottom-dashed">
                <h5 class="card-title mb-0">Device Audit Report</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Type</th>
                                <th>Brand / Model</th>
                                <th>Serial No</th>
                                <th>OS</th>
                                <th>Purchase Date</th>
                                <th>Existing Issues</th>
                                <th>Warranty</th>
                                <th>Warranty Expiry</th>
                                <th>AMC Price (₹)</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($audit->devices as $i => $device)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><span class="badge bg-secondary">{{ $device->device_type }}</span></td>
                                <td><strong>{{ $device->brand }}</strong><br><small>{{ $device->model }}</small></td>
                                <td><code>{{ $device->serial_number ?? '—' }}</code></td>
                                <td>{{ $device->os_version ?? '—' }}</td>
                                <td>{{ $device->purchase_date ? \Carbon\Carbon::parse($device->purchase_date)->format('d M Y') : '—' }}</td>
                                <td>
                                    @if($device->existing_issues)
                                        <span class="text-danger small">{{ Str::limit($device->existing_issues, 50) }}</span>
                                    @else
                                        <span class="text-muted">None</span>
                                    @endif
                                </td>
                                <td>
                                    @if($device->warranty_status === 'in_warranty')
                                        <span class="badge bg-success">In Warranty</span>
                                    @elseif($device->warranty_status === 'expired')
                                        <span class="badge bg-danger">Expired</span>
                                    @else
                                        <span class="badge bg-secondary">Unknown</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $device->warranty_expiry_date ? \Carbon\Carbon::parse($device->warranty_expiry_date)->format('d M Y') : '—' }}
                                </td>
                                <td>
                                    @if($device->amc_suggested_price)
                                        <strong>₹{{ number_format($device->amc_suggested_price, 0) }}</strong>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($audit->status !== 'completed')
                                    <form action="{{ route('audit.device.delete', [$audit->id, $device->id]) }}" method="POST"
                                        onsubmit="return confirm('Remove this device?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">
                                    No devices added yet.
                                    <a href="{{ route('audit.device.add', $audit->id) }}">Add first device</a>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                        @if($audit->devices->count() > 0)
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="9" class="text-end">Total Suggested AMC Value:</th>
                                <th>₹{{ number_format($audit->devices->sum('amc_suggested_price'), 0) }}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

{{-- Import Devices Excel Modal --}}
<div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="{{ route('audit.device.import-excel', $audit->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-header px-4 py-3 border-bottom">
                    <h5 class="modal-title fw-semibold" id="importExcelModalLabel">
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
                        <label for="audit_excel_file" class="form-label fw-semibold">Select Excel / CSV File <span class="text-danger">*</span></label>
                        <input type="file" name="excel_file" id="audit_excel_file" class="form-control" accept=".xlsx,.csv" required>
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
@endsection
