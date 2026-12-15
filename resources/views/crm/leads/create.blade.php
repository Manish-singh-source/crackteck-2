@extends('crm/layouts/master')

@section('content')
    <div class="content">
        <div class="container-fluid">

            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="#">Home</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Leads</li>
                            <li class="breadcrumb-item active" aria-current="page">Add Leads</li>
                        </ol>
                    </nav>
                </div>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="row">
                <div class="col-12">
                    <form action="{{ route('leads.store') }}" method="POST" id="orderForm">
                        @csrf
                        <input type="hidden" name="prospect_mode" id="prospect_mode" value="{{ old('prospect_mode', 'existing') }}">

                        <div class="row">
                            <div class="col-lg-12">

                                {{-- ── CONTACT INFORMATION ── --}}
                                <div class="card">
                                    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                        <h5 class="card-title mb-0">Contact Information</h5>
                                        <div class="btn-group" role="group">
                                            <input type="radio" class="btn-check" name="_mode_toggle" id="mode_existing" value="existing"
                                                {{ old('prospect_mode', 'existing') === 'existing' ? 'checked' : '' }}>
                                            <label class="btn btn-outline-primary btn-sm" for="mode_existing">Existing Customer</label>

                                            <input type="radio" class="btn-check" name="_mode_toggle" id="mode_new" value="new"
                                                {{ old('prospect_mode') === 'new' ? 'checked' : '' }}>
                                            <label class="btn btn-outline-success btn-sm" for="mode_new">New Prospect</label>
                                        </div>
                                    </div>
                                    <div class="card-body">

                                        {{-- Existing customer search --}}
                                        <div id="existing_customer_section" class="row"
                                            style="{{ old('prospect_mode') === 'new' ? 'display:none' : '' }}">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="customer_search" class="form-label">Search Existing Customer</label>
                                                    <input type="text" id="customer_search" class="form-control"
                                                        placeholder="Type name, email or phone..." autocomplete="off">
                                                    <div id="customer_suggestions" class="dropdown-menu w-100"></div>
                                                </div>
                                                <input type="hidden" id="customer_id" name="customer_id">
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Email</label>
                                                    <input type="email" class="form-control" id="email" name="email"
                                                        value="{{ old('email') }}" readonly>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- New prospect direct entry --}}
                                        <div id="new_prospect_section" class="row"
                                            style="{{ old('prospect_mode') !== 'new' ? 'display:none' : '' }}">
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label class="form-label">First Name <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control @error('new_first_name') is-invalid @enderror"
                                                        name="new_first_name" value="{{ old('new_first_name') }}" placeholder="First Name">
                                                    @error('new_first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label class="form-label">Last Name</label>
                                                    <input type="text" class="form-control" name="new_last_name"
                                                        value="{{ old('new_last_name') }}" placeholder="Last Name">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label class="form-label">Phone <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control @error('new_phone') is-invalid @enderror"
                                                        name="new_phone" value="{{ old('new_phone') }}" placeholder="Phone Number">
                                                    @error('new_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label class="form-label">Email</label>
                                                    <input type="email" class="form-control @error('new_email') is-invalid @enderror"
                                                        name="new_email" value="{{ old('new_email') }}" placeholder="Email (optional)">
                                                    @error('new_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                        </div>

                                    </div>
                                </div>

                                {{-- ── ADDRESS / BRANCH ── --}}
                                <div class="card">
                                    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                        <h5 class="card-title mb-0">Address / Branch Information</h5>
                                        <div class="d-flex gap-2 align-items-center">
                                            <select id="customer_address_select" class="form-select form-select-sm"
                                                style="min-width: 260px; display:none;">
                                                <option value="">Select Customer Address</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            {{-- Hidden in New Prospect mode (name/phone come from contact section above) --}}
                                            <div id="address_name_phone_row" class="col-md-12 p-0" style="{{ old('prospect_mode') === 'new' ? 'display:none' : '' }}">
                                                <div class="row">
                                                    <div class="col-md-4">
                                                        <div class="mb-3">
                                                            <label for="shipping_first_name" class="form-label">First Name</label>
                                                            <input type="text" class="form-control"
                                                                id="shipping_first_name" name="shipping_first_name"
                                                                value="{{ old('shipping_first_name') }}" readonly>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="mb-3">
                                                            <label for="shipping_last_name" class="form-label">Last Name</label>
                                                            <input type="text" class="form-control"
                                                                id="shipping_last_name" name="shipping_last_name"
                                                                value="{{ old('shipping_last_name') }}" readonly>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="mb-3">
                                                            <label for="shipping_phone" class="form-label">Phone</label>
                                                            <input type="text" class="form-control"
                                                                id="shipping_phone" name="shipping_phone"
                                                                value="{{ old('shipping_phone') }}" readonly>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <input type="hidden" id="shipping_address_id" name="shipping_address_id">
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="shipping_address1" class="form-label">Address Line 1 <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control @error('shipping_address1') is-invalid @enderror"
                                                        id="shipping_address1" name="shipping_address1"
                                                        value="{{ old('shipping_address1') }}"
                                                        {{ old('prospect_mode') !== 'new' ? 'readonly' : '' }}>
                                                    @error('shipping_address1')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="shipping_address2" class="form-label">Address Line 2</label>
                                                    <input type="text" class="form-control"
                                                        id="shipping_address2" name="shipping_address2"
                                                        value="{{ old('shipping_address2') }}"
                                                        {{ old('prospect_mode') !== 'new' ? 'readonly' : '' }}>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label for="shipping_city" class="form-label">City <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control @error('shipping_city') is-invalid @enderror"
                                                        id="shipping_city" name="shipping_city"
                                                        value="{{ old('shipping_city') }}"
                                                        {{ old('prospect_mode') !== 'new' ? 'readonly' : '' }}>
                                                    @error('shipping_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label for="shipping_state" class="form-label">State <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control @error('shipping_state') is-invalid @enderror"
                                                        id="shipping_state" name="shipping_state"
                                                        value="{{ old('shipping_state') }}"
                                                        {{ old('prospect_mode') !== 'new' ? 'readonly' : '' }}>
                                                    @error('shipping_state')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label for="shipping_pincode" class="form-label">Pincode <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control @error('shipping_pincode') is-invalid @enderror"
                                                        id="shipping_pincode" name="shipping_pincode"
                                                        value="{{ old('shipping_pincode') }}"
                                                        {{ old('prospect_mode') !== 'new' ? 'readonly' : '' }}>
                                                    @error('shipping_pincode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label for="shipping_country" class="form-label">Country <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control"
                                                        id="shipping_country" name="shipping_country"
                                                        value="{{ old('shipping_country', 'India') }}"
                                                        {{ old('prospect_mode') !== 'new' ? 'readonly' : '' }}>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- ── LEAD DETAILS ── --}}
                                <div class="card">
                                    <div class="card-header border-bottom-dashed">
                                        <h5 class="card-title mb-0">Lead Details</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label">Lead Category <span class="text-danger">*</span></label>
                                                <select name="lead_category" id="lead_category" class="form-select" required>
                                                    <option value="">-- Select Category --</option>
                                                    <option value="product" @selected(old('lead_category') === 'product')>Product</option>
                                                    <option value="service" @selected(old('lead_category') === 'service')>Service</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Requirement <span class="text-danger">*</span></label>
                                                <select name="requirement_type" id="requirement_type" class="form-select" required>
                                                    <option value="">-- Select Requirement --</option>
                                                    <optgroup label="Products">
                                                        <option value="servers">Servers</option><option value="cctv">CCTV</option>
                                                        <option value="biometric">Biometric</option><option value="networking">Networking</option>
                                                        <option value="laptops">Laptops</option><option value="desktops">Desktops</option>
                                                        <option value="accessories">Accessories</option><option value="other">Other Product</option>
                                                    </optgroup>
                                                    <optgroup label="Services">
                                                        <option value="amc">AMC</option><option value="installation">Installation</option>
                                                        <option value="repair">Repair</option><option value="maintenance">Maintenance</option>
                                                        <option value="consulting">Consulting</option><option value="other_service">Other Service</option>
                                                    </optgroup>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                @include('components.form.input', ['label' => 'Budget Range', 'name' => 'budget_range', 'type' => 'text', 'placeholder' => 'e.g. 10K-50K'])
                                            </div>

                                            <div id="product_lead_fields" class="row g-3 mt-1" style="display:none">
                                                <div class="col-md-3"><label class="form-label">Product Name</label><input name="product_name" class="form-control" placeholder="e.g. Dell Laptop"></div>
                                                <div class="col-md-3"><label class="form-label">Brand</label><input name="product_brand" class="form-control" placeholder="e.g. Dell"></div>
                                                <div class="col-md-3"><label class="form-label">Model</label><input name="product_model" class="form-control" placeholder="Model number"></div>
                                                <div class="col-md-3"><label class="form-label">Quantity</label><input name="product_quantity" type="number" min="1" class="form-control" placeholder="1"></div>
                                                <div class="col-12"><label class="form-label">Product Requirements</label><textarea name="product_requirements" class="form-control" rows="2" placeholder="Specifications or product requirements"></textarea></div>
                                            </div>

                                            <div id="service_lead_fields" class="row g-3 mt-1" style="display:none">
                                                <div class="col-md-3"><label class="form-label">Service Type</label><select name="service_type" class="form-select"><option value="">-- Select Service --</option><option value="amc">AMC</option><option value="installation">Installation</option><option value="repair">Repair</option><option value="maintenance">Maintenance</option><option value="consulting">Consulting</option></select></div>
                                                <div class="col-md-3"><label class="form-label">Service Name</label><input name="service_name" class="form-control" placeholder="e.g. Onsite AMC"></div>
                                                <div class="col-md-3"><label class="form-label">Service Location</label><input name="service_location" class="form-control" placeholder="Customer site / branch"></div>
                                                <div class="col-md-3"><label class="form-label">Preferred Date</label><input name="service_preferred_date" type="date" class="form-control"></div>
                                                <div class="col-12"><label class="form-label">Service Requirements</label><textarea name="service_requirements" class="form-control" rows="2" placeholder="Describe the required service"></textarea></div>
                                                <div class="col-12">
                                                    <div class="d-flex justify-content-between align-items-center mb-2"><label class="form-label mb-0">Related Products / Audit Items</label><button type="button" class="btn btn-outline-primary btn-sm" id="add_service_product">Add Product</button></div>
                                                    <div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Product</th><th>Type</th><th>Brand</th><th>Model</th><th>MAC / Serial</th><th>Purchase Date</th><th></th></tr></thead><tbody id="service_products_body"><tr class="service-product-row"><td><input name="service_products[0][product_name]" class="form-control form-control-sm"></td><td><input name="service_products[0][product_type]" class="form-control form-control-sm"></td><td><input name="service_products[0][brand_name]" class="form-control form-control-sm"></td><td><input name="service_products[0][model_number]" class="form-control form-control-sm"></td><td><input name="service_products[0][mac_address]" class="form-control form-control-sm"></td><td><input name="service_products[0][purchase_date]" type="date" class="form-control form-control-sm"></td><td><button type="button" class="btn btn-outline-danger btn-sm remove-service-product">×</button></td></tr></tbody></table></div>
                                                </div>
                                            </div>

                                            <div class="col-md-3">@include('components.form.select', ['label' => 'Urgency', 'name' => 'urgency', 'options' => ['' => '--Select Urgency--', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical']])</div>
                                            <div class="col-md-3">@include('components.form.select', ['label' => 'Lead Status', 'name' => 'status', 'options' => ['' => '--Select Status--', 'new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'proposal' => 'Proposal', 'won' => 'Won', 'lost' => 'Lost', 'nurture' => 'Nurtured']])</div>
                                            <div class="col-md-3">@include('components.form.select', ['label' => 'Sales Person', 'name' => 'sales_person_id', 'options' => $salesPersons->pluck('first_name', 'id')->prepend('--Select Sales Person--', '')])</div>
                                            <div class="col-md-3">@include('components.form.input', ['label' => 'Estimated Value', 'name' => 'estimated_value', 'type' => 'number', 'placeholder' => 'Enter Estimated Value'])</div>
                                            <div class="col-12"><label class="form-label">Additional Notes</label><textarea name="notes" class="form-control" rows="2" placeholder="Any additional notes"></textarea></div>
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
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function () {
            let lastCustomer = null;
            const isNewMode = () => $('#prospect_mode').val() === 'new';

            function syncLeadCategoryFields() {
                const category = $('#lead_category').val();
                $('#product_lead_fields').toggle(category === 'product');
                $('#service_lead_fields').toggle(category === 'service');
                $('#product_lead_fields input, #product_lead_fields textarea').prop('disabled', category !== 'product');
                $('#service_lead_fields input, #service_lead_fields select, #service_lead_fields textarea').prop('disabled', category !== 'service');
            }

            $('#lead_category').on('change', syncLeadCategoryFields);
            syncLeadCategoryFields();
            $('#requirement_type').on('change', function () {
                const value = $(this).val();
                const productTypes = ['servers', 'cctv', 'biometric', 'networking', 'laptops', 'desktops', 'accessories', 'other'];
                $('#lead_category').val(productTypes.includes(value) ? 'product' : 'service').trigger('change');
                if ($('#service_lead_fields select').val() === '') $('#service_lead_fields select').val(value);
            });
            const oldRequirement = @json(old('requirement_type'));
            if (oldRequirement) $('#requirement_type').val(oldRequirement).trigger('change');
            let serviceProductIndex = 1;
            $('#add_service_product').on('click', function () {
                const i = serviceProductIndex++;
                $('#service_products_body').append(`<tr class="service-product-row"><td><input name="service_products[${i}][product_name]" class="form-control form-control-sm"></td><td><input name="service_products[${i}][product_type]" class="form-control form-control-sm"></td><td><input name="service_products[${i}][brand_name]" class="form-control form-control-sm"></td><td><input name="service_products[${i}][model_number]" class="form-control form-control-sm"></td><td><input name="service_products[${i}][mac_address]" class="form-control form-control-sm"></td><td><input name="service_products[${i}][purchase_date]" type="date" class="form-control form-control-sm"></td><td><button type="button" class="btn btn-outline-danger btn-sm remove-service-product">×</button></td></tr>`);
            });
            $(document).on('click', '.remove-service-product', function () {
                if ($('#service_products_body .service-product-row').length > 1) $(this).closest('tr').remove();
            });

            // ── Mode toggle ──
            $('input[name="_mode_toggle"]').on('change', function () {
                const mode = $(this).val();
                $('#prospect_mode').val(mode);

                if (mode === 'new') {
                    $('#existing_customer_section').hide();
                    $('#new_prospect_section').show();
                    $('#customer_address_select').hide();
                    $('#address_name_phone_row').hide();
                    $('#shipping_address1, #shipping_address2, #shipping_city, #shipping_state, #shipping_pincode, #shipping_country')
                        .prop('readonly', false);
                } else {
                    $('#existing_customer_section').show();
                    $('#new_prospect_section').hide();
                    $('#address_name_phone_row').show();
                    $('#shipping_first_name, #shipping_last_name, #shipping_phone, #shipping_address1, #shipping_address2, #shipping_city, #shipping_state, #shipping_pincode, #shipping_country')
                        .prop('readonly', true);
                }
            });

            // ── Customer search ──
            $('#customer_search').on('input', function () {
                const query = $(this).val().trim();
                if (query.length < 2) {
                    $('#customer_suggestions').removeClass('show').hide();
                    return;
                }
                $.ajax({
                    url: '{{ route('leads.search-customers') }}',
                    method: 'GET',
                    data: { q: query },
                    success: function (response) {
                        if (!response || response.length === 0) {
                            $('#customer_suggestions').html('<a class="dropdown-item" href="#">No customers found</a>').show();
                            return;
                        }
                        let suggestions = '';
                        response.forEach(function (customer) {
                            const fullName = `${customer.first_name ?? ''} ${customer.last_name ?? ''}`.trim();
                            const addresses = customer.address_details || [];
                            suggestions += `<a class="dropdown-item customer-suggestion" href="#"
                                data-id="${customer.id}"
                                data-name="${fullName}"
                                data-email="${customer.email ?? ''}"
                                data-phone="${customer.phone ?? ''}"
                                data-addresses='${JSON.stringify(addresses)}'>
                                ${fullName} — ${customer.email ?? customer.phone ?? ''}
                            </a>`;
                        });
                        $('#customer_suggestions').html(suggestions).addClass('show').show();
                    },
                    error: function () {
                        $('#customer_suggestions').html('<a class="dropdown-item" href="#">No customers found</a>').show();
                    }
                });
            });

            // ── Suggestion click ──
            $(document).on('click', '.customer-suggestion', function (e) {
                e.preventDefault();
                const id        = $(this).data('id');
                const name      = $(this).data('name');
                const email     = $(this).data('email');
                const phone     = $(this).data('phone');
                const addresses = $(this).data('addresses') || [];

                $('#customer_id').val(id);
                $('#customer_search').val(name);
                $('#email').val(email);
                lastCustomer = { id, name, email, phone, addresses };

                const $sel = $('#customer_address_select').empty();
                if (!addresses.length) {
                    $sel.append('<option value="">No saved addresses found</option>').show();
                } else {
                    $sel.append('<option value="">Select Customer Address</option>');
                    addresses.forEach(function (addr, idx) {
                        const label = [addr.address1, addr.address2, addr.city, addr.state, addr.pincode, addr.country]
                            .filter(Boolean).join(', ');
                        $sel.append(`<option value="${idx}">${label}</option>`);
                    });
                    $sel.show();
                    if (addresses.length === 1) $sel.val(0).trigger('change');
                }
                $('#customer_suggestions').removeClass('show').hide();
            });

            // ── Address dropdown change ──
            $('#customer_address_select').on('change', function () {
                const index = $(this).val();
                if (!lastCustomer || index === '') return;
                const addr = lastCustomer.addresses[index];
                if (!addr) return;
                $('#shipping_first_name').val(addr.first_name || lastCustomer.name.split(' ')[0] || '');
                $('#shipping_last_name').val(addr.last_name  || lastCustomer.name.split(' ').slice(1).join(' ') || '');
                $('#shipping_phone').val(addr.phone      || lastCustomer.phone || '');
                $('#shipping_address_id').val(addr.id);
                $('#shipping_address1').val(addr.address1 || '');
                $('#shipping_address2').val(addr.address2 || '');
                $('#shipping_city').val(addr.city     || '');
                $('#shipping_state').val(addr.state    || '');
                $('#shipping_pincode').val(addr.pincode  || '');
                $('#shipping_country').val(addr.country  || 'India');
            });

            // ── Form submit validation ──
            $('#orderForm').on('submit', function (e) {
                if (isNewMode()) {
                    // copy prospect name/phone into shipping fields so backend receives them
                    $('#shipping_first_name').val($('input[name="new_first_name"]').val());
                    $('#shipping_last_name').val($('input[name="new_last_name"]').val());
                    $('#shipping_phone').val($('input[name="new_phone"]').val());
                } else if (!$('#customer_id').val()) {
                    e.preventDefault();
                    alert('Please search and select an existing customer, or switch to "New Prospect".');
                    return false;
                }
            });

            // ── Hide dropdown on outside click ──
            $(document).on('click', function (e) {
                if (!$(e.target).closest('#customer_search, #customer_suggestions').length) {
                    $('#customer_suggestions').hide();
                }
            });
        });
    </script>
@endsection
