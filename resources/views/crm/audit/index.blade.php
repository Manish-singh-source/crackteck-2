@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">

        <div class="py-3 d-flex align-items-center justify-content-between">
            <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('crm/index') }}">Home</a></li>
                    <li class="breadcrumb-item active">Audits</li>
                </ol>
            </nav>
            <a href="{{ route('audit.create') }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus me-1"></i> Assign New Audit
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif

        <div class="card">
            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">All Audit Assignments</h5>
                <div class="d-flex gap-2">
                    <span class="badge bg-warning text-dark">Pending</span>
                    <span class="badge bg-info">In Progress</span>
                    <span class="badge bg-success">Completed</span>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Lead / Client</th>
                                <th>Field Executive</th>
                                <th>Scheduled Date</th>
                                <th>Location</th>
                                <th>Devices</th>
                                <th>Status</th>
                                <th>Submitted</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($audits as $audit)
                            <tr>
                                <td>{{ $audit->id }}</td>
                                <td>
                                    <strong>{{ $audit->lead->customer->first_name ?? '—' }} {{ $audit->lead->customer->last_name ?? '' }}</strong><br>
                                    <small class="text-muted">{{ $audit->lead->lead_number ?? '' }}</small>
                                </td>
                                <td>{{ $audit->fieldExecutive->first_name ?? '—' }} {{ $audit->fieldExecutive->last_name ?? '' }}</td>
                                <td>{{ $audit->scheduled_date ? \Carbon\Carbon::parse($audit->scheduled_date)->format('d M Y') : '—' }}</td>
                                <td>{{ $audit->location ?? '—' }}</td>
                                <td><span class="badge bg-secondary">{{ $audit->devices->count() }} devices</span></td>
                                <td>
                                    @if($audit->status === 'completed')
                                        <span class="badge bg-success">Completed</span>
                                    @elseif($audit->status === 'in_progress')
                                        <span class="badge bg-info">In Progress</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    @endif
                                </td>
                                <td>{{ $audit->submitted_at ? \Carbon\Carbon::parse($audit->submitted_at)->format('d M Y') : '—' }}</td>
                                <td>
                                    <a href="{{ route('audit.view', $audit->id) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">No audits assigned yet. <a href="{{ route('audit.create') }}">Assign one now</a>.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection
