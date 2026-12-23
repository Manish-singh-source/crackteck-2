@extends('crm/layouts/master')

@section('content')
    <div class="content">


        <div class="container-fluid">

            <div class="bradcrumb pt-3 ps-2 bg-light">
                <div class="row ">
                    <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="#">Home</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Meetings</li>
                            <li class="breadcrumb-item active" aria-current="page">Create Meeting</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="py-1 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0"></h4>
                </div>
            </div>

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="row">
                <div class="col-12">
                    <form action="{{ route('meets.store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('POST')
                        <div class="row">
                            <div class="col-lg-12">
                                <div class="card">
                                    <div class="card-header border-bottom-dashed">
                                        <div class="row g-4 align-items-center">
                                            <div class="col-sm">
                                                <h5 class="card-title mb-0">
                                                    Meeting Scheduler
                                                </h5>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-6">
                                                <label for="warehouse" class="form-label">Lead Id <span
                                                        class="text-danger">*</span></label>
                                                <select required name="lead_id" id="lead_id" class="form-select w-100">
                                                    <option value="" selected disabled>-- Select Lead Id --</option>
                                                    @foreach ($leads as $lead)
                                                        <option value="{{ $lead->id }}"
                                                            {{ old('lead_id') == $lead->id ? 'selected' : '' }}>
                                                            {{ $lead->id . ' - ' . $lead->lead_number }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if ($errors->has('lead_id'))
                                                    <span class="text-danger">{{ $errors->first('lead_id') }}</span>
                                                @endif
                                            </div>

                                            <div class="col-6">
                                                @include('components.form.input', [
                                                    'label' => 'Client / Lead Name',
                                                    'name' => 'client_name',
                                                    'type' => 'text',
                                                    'placeholder' => 'Select Lead',
                                                    'readonly' => true,
                                                ])
                                            </div>

                                            <div class="col-6">
                                                @include('components.form.input', [
                                                    'label' => 'Sales Person Name',
                                                    'name' => 'staff_name',
                                                    'id' => 'staff_name',
                                                    'type' => 'text',
                                                    'placeholder' => 'Select Lead',
                                                    'readonly' => true,
                                                ])
                                            </div>

                                            <div class="col-6 d-none">
                                                @include('components.form.input', [
                                                    'label' => 'Sales Person Name',
                                                    'name' => 'staff_id',
                                                    'id' => 'staff_id',
                                                    'type' => 'text',
                                                    'placeholder' => 'Select Lead',
                                                    'readonly' => true,
                                                ])
                                            </div>

                                            <div class="col-6">
                                                @include('components.form.input', [
                                                    'label' => 'Meeting Title',
                                                    'name' => 'meet_title',
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Meeting Title',
                                                ])
                                            </div>

                                            <div class="col-6">
                                                @include('components.form.input', [
                                                    'label' => 'Date',
                                                    'name' => 'date',
                                                    'type' => 'date',
                                                ])
                                            </div>

                                            <div class="col-6">
                                                @include('components.form.input', [
                                                    'label' => 'Time',
                                                    'name' => 'time',
                                                    'type' => 'time',
                                                ])
                                            </div>

                                            <div class="col-6">
                                                @include('components.form.select', [
                                                    'label' => 'Meeting Type',
                                                    'name' => 'meeting_type',
                                                    'options' => [
                                                        '' => '--Select Meeting Type--',
                                                        'onsite_demo' => 'Onsite Demo',
                                                        'virtual_meeting' => 'Virtual Meeting',
                                                        'technical_visit' => 'Technical Visit',
                                                        'business_meeting' => 'Business Meeting',
                                                        'other' => 'Other',
                                                    ],
                                                ])
                                            </div>

                                            <div class="col-6">
                                                @include('components.form.input', [
                                                    'label' => 'Location / Meeting Link',
                                                    'name' => 'location',
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Location / Meeting Link',
                                                ])
                                            </div>
                                            
                                            <div class="col-6">
                                                <label for="meetAgenda" class="form-label">Meeting Agenda<span
                                                        class="text-danger">*</span></label>
                                                <textarea name="meetAgenda" id="meetAgenda" class="form-control"></textarea>
                                            </div>
                                            <div class="col-6">
                                                <label for="followUp" class="form-label">Follow-up Task<span
                                                        class="text-danger">*</span></label>
                                                <textarea name="followUp" id="followUp" class="form-control"></textarea>
                                            </div>
                                            
                                            <div class="col-6">
                                                @include('components.form.input', [
                                                    'label' => 'Attachments',
                                                    'name' => 'attachment',
                                                    'type' => 'file',
                                                    'placeholder' => 'Enter Attachments',
                                                ])
                                            </div>
                                            <div class="col-6">
                                                @include('components.form.select', [
                                                    'label' => 'Status',
                                                    'name' => 'status',
                                                    'options' => [
                                                        '' => '--Select Status--',
                                                        'scheduled' => 'Scheduled',
                                                        'confirmed' => 'Confirmed',
                                                        'completed' => 'Completed',
                                                        'cancelled' => 'Cancelled',
                                                        'rescheduled' => 'Rescheduled',
                                                    ],
                                                ])
                                            </div>
                                        </div>
                                    </div>
                                </div>

                            </div>

                            <div class="col-lg-12">
                                <div class="text-start mb-3">
                                    <button type="submit" class="btn btn-success w-sm waves ripple-light">
                                        Submit
                                    </button>
                                </div>
                            </div>

                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('lead_id').addEventListener('change', function() {
            let leadId = this.value;

            if (leadId) {
                // Send GET request to fetch lead data
                fetch(`{{ url('/demo') }}/crm/fetch-leads/${leadId}`)
                    .then(response => {
                        console.log('Response status:', response.status);
                        if (!response.ok) {
                            throw new Error(`Network response was not ok: ${response.status}`);
                        }
                        return response.json();
                    })
                    .then(data => {
                        console.log('Data:', data);
                        // If no error in data, update the form fields
                        if (!data.error) {
                            document.querySelector('[name="staff_name"]').value = data.staff_name || '';
                            document.querySelector('[name="staff_id"]').value = data.staff_id || '';
                            document.querySelector('[name="client_name"]').value = data.client_name || '';
                        } else {
                            alert('Error: ' + data.error);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('An error occurred while fetching the lead data: ' + error.message);
                    });
            }
        });
    </script>
@endsection
