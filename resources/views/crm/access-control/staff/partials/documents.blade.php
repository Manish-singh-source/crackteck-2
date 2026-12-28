{{-- Identity, bank and verification documents on the staff details page. --}}
@php
    $aadhar = $staff->aadharDetails;
    $pan = $staff->panDetails;
    $bank = $staff->bankDetails;
    $vehicle = $staff->vehicleDetails;
    $police = $staff->policeVerification;

    // Card title => [text rows (label => value), files (label => path)]
    $groups = [
        'Aadhaar Card' => [
            ['Aadhaar Number' => $aadhar?->aadhar_number],
            ['Aadhaar Front' => $aadhar?->aadhar_front_path, 'Aadhaar Back' => $aadhar?->aadhar_back_path],
        ],
        'PAN Card' => [
            ['PAN Number' => $pan?->pan_number],
            ['PAN Card Front' => $pan?->pan_card_front_path, 'PAN Card Back' => $pan?->pan_card_back_path],
        ],
        'Bank Details' => [
            ['Account Holder' => $bank?->bank_acc_holder_name, 'Account Number' => $bank?->bank_acc_number, 'Bank Name' => $bank?->bank_name, 'IFSC Code' => $bank?->ifsc_code],
            ['Passbook' => $bank?->passbook_pic],
        ],
        'Driving Licence' => [
            ['Licence Number' => $vehicle?->driving_license_no, 'Vehicle Number' => $vehicle?->vehicle_number],
            ['Licence Front' => $vehicle?->driving_license_front_path, 'Licence Back' => $vehicle?->driving_license_back_path],
        ],
        'Police Verification' => [
            ['Verification Status' => $police?->police_verification_status ? ucfirst($police->police_verification_status) : null],
            ['Police Certificate' => $police?->police_certificate],
        ],
    ];
@endphp

@foreach ($groups as $title => [$details, $files])
    <div class="col-12 mb-4">
        <div class="card shadow-none p-lg-3">
            <div class="border-bottom-dashed">
                <h5 class="card-title mb-0">{{ $title }}</h5>
            </div>
            <div class="card-body">
                <ul class="list-group list-group-flush">
                    @foreach ($details as $label => $value)
                        <li class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                            <span class="fw-semibold text-break">{{ $label }} :</span>
                            <span class="text-break">{{ $value ?: 'N/A' }}</span>
                        </li>
                    @endforeach
                    @foreach ($files as $label => $path)
                        <li class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                            <span class="fw-semibold text-break">{{ $label }} :</span>
                            <span>
                                @if ($path)
                                    <a href="{{ asset($path) }}" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                @else
                                    Not uploaded
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endforeach
