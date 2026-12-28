{{-- Same soft badge colours as the Status column. data-status is read by the page's filter. --}}
@php
    $badgeColor = [
        'pending' => 'warning',
        'approved' => 'success',
        'admin_approved' => 'info',
        'assigned_engineer' => 'primary',
        'engineer_approved' => 'success',
        'engineer_not_approved' => 'danger',
        'rejected' => 'danger',
        'cancelled' => 'danger',
        'in_transfer' => 'warning',
        'in_progress' => 'primary',
        'processing' => 'info',
        'processed' => 'primary',
        'picking' => 'info',
        'picked' => 'dark',
        'completed' => 'success',
    ][$status] ?? 'secondary';
    $badgeLabel = $status === 'assigned_engineer' ? 'Engineer Assigned' : ucwords(str_replace('_', ' ', (string) $status));
@endphp
<span class="badge bg-{{ $badgeColor }}-subtle text-{{ $badgeColor }} fw-semibold" data-status="{{ $status }}">{{ $badgeLabel }}</span>
