<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Audit Report #{{ $audit->id }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm;
        }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            margin: 0;
            padding: 18px;
            color: #2c3e50;
            font-size: 11px;
            line-height: 1.4;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #2c3e50;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .doc-title {
            font-size: 20px;
            font-weight: bold;
            color: #0d6efd;
            text-align: right;
        }
        .muted {
            color: #6c757d;
            font-size: 10px;
        }
        .danger {
            color: #dc3545;
            font-size: 10px;
        }
        .box {
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 8px 10px;
            background-color: #f8f9fa;
            margin-bottom: 12px;
        }
        .box-title {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            color: #495057;
            margin-bottom: 5px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .summary-table td {
            border: 1px solid #dee2e6;
            padding: 8px;
            text-align: center;
            background: #ffffff;
        }
        .summary-val {
            font-size: 16px;
            font-weight: bold;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .items-table th {
            background-color: #2c3e50;
            color: #ffffff;
            padding: 7px 6px;
            text-align: left;
            font-size: 10px;
        }
        .items-table td {
            padding: 7px 6px;
            border-bottom: 1px solid #dee2e6;
            vertical-align: top;
            font-size: 10px;
        }
        .items-table tfoot td, .items-table tfoot th {
            background-color: #f8f9fa;
            padding: 8px 6px;
            border-top: 2px solid #2c3e50;
            font-weight: bold;
        }
        .text-right {
            text-align: right;
        }
        .footer {
            margin-top: 18px;
            border-top: 1px solid #dee2e6;
            padding-top: 8px;
            text-align: center;
            color: #6c757d;
            font-size: 10px;
        }
    </style>
</head>
<body>
    @php
        $customer = $audit->lead?->customer;
        $logoPath = public_path('frontend-assets/images/logo/header-logo.png');
        $logoDataUri = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;
    @endphp

    <table class="header-table" cellpadding="0" cellspacing="0">
        <tr>
            <td>
                @if ($logoDataUri)
                    <img src="{{ $logoDataUri }}" alt="SRB Computers" style="height: 34px; width: auto; margin-bottom: 4px;">
                @else
                    <div style="font-size: 18px; font-weight: bold;">SRB Computers</div>
                @endif
                <div class="muted">IT Hardware, AMC &amp; Service Solutions</div>
            </td>
            <td class="text-right">
                <div class="doc-title">DEVICE AUDIT REPORT</div>
                <div><strong>Audit #{{ $audit->id }}</strong> &nbsp;|&nbsp; Status: {{ ucwords(str_replace('_', ' ', $audit->status)) }}</div>
            </td>
        </tr>
    </table>

    <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom: 10px;">
        <tr>
            <td width="50%" valign="top">
                <div class="box" style="margin-right: 8px; margin-bottom: 0;">
                    <div class="box-title">Client &amp; Lead Details</div>
                    <div><strong>Client:</strong> {{ trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: '—' }}</div>
                    <div><strong>Lead No:</strong> {{ $audit->lead?->lead_number ?? ('#' . $audit->lead_id) }}</div>
                    <div><strong>Location:</strong> {{ $audit->location ?? '—' }}</div>
                    <div><strong>Client Contact:</strong> {{ $audit->client_contact ?? ($customer->phone ?? '—') }}</div>
                </div>
            </td>
            <td width="50%" valign="top">
                <div class="box" style="margin-bottom: 0;">
                    <div class="box-title">Assignment Details</div>
                    <div><strong>Field Executive:</strong> {{ trim(($audit->fieldExecutive->first_name ?? '') . ' ' . ($audit->fieldExecutive->last_name ?? '')) ?: '—' }}</div>
                    <div><strong>Assigned By:</strong> {{ trim(($audit->assignedBy->first_name ?? '') . ' ' . ($audit->assignedBy->last_name ?? '')) ?: '—' }}</div>
                    <div><strong>Scheduled Date:</strong> {{ $audit->scheduled_date ? \Carbon\Carbon::parse($audit->scheduled_date)->format('d M Y') : '—' }}</div>
                    <div><strong>Submitted At:</strong> {{ $audit->submitted_at ? \Carbon\Carbon::parse($audit->submitted_at)->format('d M Y, h:i A') : '—' }}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td width="25%">
                <div class="summary-val" style="color:#0d6efd;">{{ $audit->devices->count() }}</div>
                <div class="muted">Total Devices</div>
            </td>
            <td width="25%">
                <div class="summary-val" style="color:#198754;">{{ $audit->devices->where('warranty_status', 'in_warranty')->count() }}</div>
                <div class="muted">In Warranty</div>
            </td>
            <td width="25%">
                <div class="summary-val" style="color:#dc3545;">{{ $audit->devices->where('warranty_status', 'expired')->count() }}</div>
                <div class="muted">Warranty Expired</div>
            </td>
            <td width="25%">
                <div class="summary-val" style="color:#fd7e14;">₹{{ number_format($audit->devices->sum('amc_suggested_price'), 2) }}</div>
                <div class="muted">Total Suggested AMC Value</div>
            </td>
        </tr>
    </table>

    @if ($audit->notes)
        <div class="box">
            <strong>Audit Notes:</strong> {{ $audit->notes }}
        </div>
    @endif

    <table class="items-table">
        <thead>
            <tr>
                <th width="3%">#</th>
                <th width="8%">Type</th>
                <th width="15%">Brand / Model</th>
                <th width="12%">Serial No.</th>
                <th width="12%">OS / Condition</th>
                <th width="10%">Purchase Date</th>
                <th width="18%">Issues / Software</th>
                <th width="12%">Warranty</th>
                <th width="10%" class="text-right">AMC Price (₹)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($audit->devices as $i => $device)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $device->device_type }}</td>
                    <td>
                        <strong>{{ $device->brand }}</strong><br>
                        <span class="muted">{{ $device->model }}</span>
                    </td>
                    <td>{{ $device->serial_number ?: '—' }}</td>
                    <td>
                        {{ $device->os_version ?: '—' }}<br>
                        <span class="muted">Cond: {{ ucfirst($device->physical_condition ?? 'good') }}</span>
                    </td>
                    <td>{{ $device->purchase_date ? \Carbon\Carbon::parse($device->purchase_date)->format('d M Y') : '—' }}</td>
                    <td>
                        @if ($device->existing_issues)
                            <div class="danger">{{ $device->existing_issues }}</div>
                        @endif
                        @if ($device->installed_software)
                            <div class="muted">SW: {{ $device->installed_software }}</div>
                        @endif
                        @if (!$device->existing_issues && !$device->installed_software)
                            —
                        @endif
                    </td>
                    <td>
                        <strong>{{ ucwords(str_replace('_', ' ', $device->warranty_status ?? 'unknown')) }}</strong>
                        @if ($device->warranty_expiry_date)
                            <br><span class="muted">Exp: {{ \Carbon\Carbon::parse($device->warranty_expiry_date)->format('d M Y') }}</span>
                        @endif
                        @if ($device->warranty_provider)
                            <br><span class="muted">{{ $device->warranty_provider }}</span>
                        @endif
                    </td>
                    <td class="text-right">
                        {{ $device->amc_suggested_price !== null ? '₹' . number_format($device->amc_suggested_price, 2) : '—' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" style="text-align:center; padding: 14px;">No devices recorded in this audit.</td>
                </tr>
            @endforelse
        </tbody>
        @if ($audit->devices->count() > 0)
            <tfoot>
                <tr>
                    <td colspan="8" class="text-right">Total Suggested AMC Value:</td>
                    <td class="text-right">₹{{ number_format($audit->devices->sum('amc_suggested_price'), 2) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">
        Generated from SRB Computers CRM on {{ now()->format('d M Y, h:i A') }}
    </div>
</body>
</html>
