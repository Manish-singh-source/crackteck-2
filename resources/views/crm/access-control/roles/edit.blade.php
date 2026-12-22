@extends('crm/layouts/master')

@section('content')
    <div class="content">

        <!-- Start Content-->
        <div class="container-fluid">
            <div class="d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0"></h4>
                </div>
            </div>


            <div class="row">
                <div class="col-12 py-4">
                    <div class="card">
                        <form action="{{ route('role.update', $roles->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="card-header">
                                <h5 class="card-title mb-0">Edit Role</h5>
                            </div><!-- end card header -->
                            <div class="card-body">
                                <div>
                                    @include('components.form.input', [
                                        'label' => 'Name',
                                        'name' => 'name',
                                        'type' => 'text',
                                        'placeholder' => 'Enter Name',
                                        'model' => $roles,
                                    ])
                                </div>

                                <div class="mt-3">
                                    <h5>
                                        Permissions
                                    </h5>

                                    @if ($roles->name === config('panel_permissions.super_admin_role', 'Super Admin'))
                                        <div class="alert alert-info">
                                            <strong>Super Admin</strong> always has every permission. The ticks below are ignored.
                                        </div>
                                    @endif
                                    @include('crm.access-control.roles.partials.permission-matrix', [
                                        'permissions' => $permissions,
                                        'assigned' => old('permission', $roles->permissions->pluck('name')->all()),
                                    ])
                                </div>

                                <div class="mt-3">
                                    <button type="submit" class="btn btn-success w-sm waves ripple-light">
                                        Submit
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div> <!-- container-fluid -->
    </div> <!-- content -->
@endsection
