@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Branches</h4>
            <p class="text-muted mb-0 fs-13">Each warehouse belongs to a branch. Stock, transfers and reports are kept per warehouse and added up per branch.</p>
        </div>
        <div class="d-flex gap-2">
            @canroute('branch-stock.index')<a href="{{ route('branch-stock.index') }}" class="btn btn-outline-primary btn-sm"><i class="mdi mdi-warehouse"></i> Branch-wise stock</a>@endcanroute
            @canroute('branch-report.index')<a href="{{ route('branch-report.index') }}" class="btn btn-outline-primary btn-sm"><i class="mdi mdi-chart-box"></i> Branch report</a>@endcanroute
        </div>
    </div>

    @include('crm.partials.flash')

    <div class="row">
        <div class="col-lg-8">
            <div class="card"><div class="card-body">
                <h5 class="card-title">Branches and their warehouses</h5>
                <table class="table table-sm align-middle">
                    <thead><tr><th>Code</th><th>Branch</th><th>City</th><th>Manager</th><th>Warehouses</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($branches as $b)
                        <tr>
                            <td>{{ $b->code }}</td>
                            <td class="fw-semibold">{{ $b->name }}</td>
                            <td>{{ $b->city ?: '—' }}</td>
                            <td>{{ $b->manager ? $b->manager->first_name.' '.$b->manager->last_name : '—' }}</td>
                            <td>@forelse ($b->warehouses as $w)<span class="badge bg-light text-dark border">{{ $w->name }}</span> @empty<span class="text-muted">none</span>@endforelse</td>
                            <td><span class="badge bg-{{ $b->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($b->status) }}</span></td>
                            <td>@canroute('branches.update')<button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#edit-branch-{{ $b->id }}">Edit</button>@endcanroute</td>
                        </tr>
                        @canroute('branches.update')
                        <tr class="collapse" id="edit-branch-{{ $b->id }}"><td colspan="7">
                            <form method="POST" action="{{ route('branches.update', $b->id) }}" class="row g-2">
                                @csrf @method('PUT')
                                @include('warehouse.branches._fields', ['branch' => $b])
                                <div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div>
                            </form>
                        </td></tr>
                        @endcanroute
                    @empty
                        <tr><td colspan="7" class="text-muted text-center">No branches yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="card-title">Warehouse → branch</h5>
                <table class="table table-sm align-middle">
                    <thead><tr><th>Warehouse</th><th>City</th><th>Branch</th></tr></thead>
                    <tbody>
                    @foreach ($warehouses as $w)
                        <tr>
                            <td>{{ $w->name }} <small class="text-muted">{{ $w->warehouse_code }}</small></td>
                            <td>{{ $w->city }}</td>
                            <td>
                                @canroute('branches.assign-warehouse')
                                <form method="POST" action="{{ route('branches.assign-warehouse') }}" class="d-flex gap-2">
                                    @csrf
                                    <input type="hidden" name="warehouse_id" value="{{ $w->id }}">
                                    <select name="branch_id" class="form-select form-select-sm" style="max-width:260px">
                                        <option value="">— No branch —</option>
                                        @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($w->branch_id == $b->id)>{{ $b->name }}</option>@endforeach
                                    </select>
                                    <button class="btn btn-sm btn-outline-primary">Set</button>
                                </form>
                                @else
                                {{ $w->branch?->name ?? '—' }}
                                @endcanroute
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div></div>
        </div>

        @canroute('branches.store')
        <div class="col-lg-4">
            <div class="card"><div class="card-body">
                <h5 class="card-title">Add branch</h5>
                <form method="POST" action="{{ route('branches.store') }}" class="row g-2">
                    @csrf
                    @include('warehouse.branches._fields', ['branch' => null])
                    <div class="col-12"><button class="btn btn-primary w-100">Add branch</button></div>
                </form>
            </div></div>
        </div>
        @endcanroute
    </div>
</div></div>
@endsection
