@extends('crm.layouts.master')

@php($A = \App\Http\Controllers\Accounts\AccountsController::class)
@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">{{ $heading }} <span class="fs-14">{{ $status }}</span></h4>
        <div class="d-flex flex-wrap gap-2">
            @foreach ($modals as $m)<button type="button" class="btn btn-sm btn-{{ ($m['danger'] ?? false) ? 'outline-danger' : ($m['id'] === 'branch' ? 'outline-secondary' : 'primary') }}" data-bs-toggle="modal" data-bs-target="#m-{{ $m['id'] }}">{{ $m['title'] }}</button>@endforeach
            @foreach ($links ?? [] as [$l, $u])<a href="{{ $u }}" class="btn btn-sm btn-outline-primary">{{ $l }}</a>@endforeach
            <a href="{{ $back }}" class="btn btn-sm btn-light">Back to list</a>
        </div>
    </div>
    @include('crm.accounts.module._top')

    <div class="row g-3 mb-3">
        @foreach ($boxes as [$label, $value])
            <div class="col-sm-6 col-xl-3"><div class="card mb-0 h-100"><div class="card-body"><div class="text-muted small">{{ $label }}</div><div class="fs-20 fw-semibold">{{ is_string($value) && ! is_numeric($value) ? $value : $A::money($value) }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row">
        @foreach ($sections as $title => $facts)
            <div class="col-lg-6"><div class="card"><div class="card-body">
                <h5 class="card-title">{{ $title }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    @foreach ($facts as $label => $value)
                        @continue($value === null || $value === '')
                        <tr><td class="text-muted" style="width: 40%">{{ $label }}</td><td style="white-space: pre-line; word-break: break-word">{{ $value }}</td></tr>
                    @endforeach
                </tbody></table>
            </div></div></div>
        @endforeach
        @if (! empty($files))
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">Attachments</h5>
                @foreach ($files as $file)<div><a href="{{ asset('storage/'.$file['path']) }}" target="_blank" rel="noopener">{{ $file['name'] }}</a></div>@endforeach
            </div></div></div>
        @endif
    </div>

    @isset($items)
        <div class="card"><div class="card-body"><h5 class="card-title">Items</h5>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>#</th><th>Product / Service</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Discount</th><th class="text-end">GST %</th><th class="text-end">Tax</th><th class="text-end">Total</th></tr></thead>
                <tbody>
                    @forelse ($items as $i)
                        <tr><td>{{ $loop->iteration }}</td><td>{{ $i['name'] }}@if ($i['desc'] && $i['desc'] !== $i['name'])<div class="text-muted small">{{ $i['desc'] }}</div>@endif @if ($i['serials'] ?? '')<div class="text-muted small">Serial No.: {{ $i['serials'] }}</div>@endif</td><td class="text-end">{{ $i['qty'] }} {{ $i['unit'] }}</td><td class="text-end">{{ $A::money($i['price']) }}</td><td class="text-end">{{ $A::money($i['discount']) }}</td><td class="text-end">{{ $i['rate'] === null ? '—' : (float) $i['rate'] }}</td><td class="text-end">{{ $i['tax'] === null ? '—' : $A::money($i['tax']) }}</td><td class="text-end">{{ $A::money($i['total']) }}</td></tr>
                    @empty<tr><td colspan="8" class="text-center text-muted">No records found</td></tr>@endforelse
                </tbody>
            </table></div>
            @if ($tax > 0)<div class="text-end text-muted small mt-2">GST in this bill: {{ $A::money($tax) }}</div>@endif
        </div></div>
    @endisset

    @if (isset($returns) && $returns->isNotEmpty())
        <div class="card"><div class="card-body"><h5 class="card-title">Purchase Returns</h5>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Date</th><th>Products and Reason</th><th>Entered By</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
                <tbody>@foreach ($returns as $x)<tr><td>{{ $x->created_at->format('d M Y') }}</td><td>{{ $x->reason }}</td><td>{{ trim($x->requester?->first_name.' '.$x->requester?->last_name) ?: '—' }}</td><td>{{ $A::badge($x->status, $x->status === 'pending' ? 'Pending Approval' : ucfirst($x->status)) }}</td><td class="text-end">{{ $A::money($x->amount) }}</td></tr>@endforeach</tbody>
            </table></div>
        </div></div>
    @endif

    @isset($payments)
        <div class="card"><div class="card-body"><h5 class="card-title">Payment History</h5>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Date</th><th>Payment No.</th><th>Mode</th><th>Reference</th><th>By</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    @forelse ($payments as $p)
                        <tr><td>{{ $p['date']->format('d M Y') }}</td><td>@if (isset($p['origin']) && \App\Support\PanelPermission::allowsRoute('accounts.receipts.show'))<a href="{{ $p['url'] }}">{{ $p['number'] }}</a>@else{{ $p['number'] }}@endif</td><td>{{ $p['mode_label'] }}</td><td>{{ $p['reference'] ?: '—' }}@if ($p['remarks'])<div class="text-muted small">{{ $p['remarks'] }}</div>@endif</td><td>{{ $p['employee'] ?: '—' }}</td>
                            <td>{{ isset($p['status']) ? $A::badge($p['status'], $p['status_label']) : $A::badge('paid', 'Paid') }}</td><td class="text-end">{{ $A::money(($p['is_refund'] ?? false) ? -$p['amount'] : $p['amount']) }}</td></tr>
                    @empty<tr><td colspan="7" class="text-center text-muted">No records found</td></tr>@endforelse
                </tbody>
            </table></div>
        </div></div>
    @endisset

    <div class="row">
        @foreach (array_filter(['Approval History' => $approvals ?? null, 'Activity Log' => $history]) as $title => $entries)
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">{{ $title }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    @forelse ($entries as $h)<tr><td class="text-muted text-nowrap">{{ $h['date']->format('d M Y, h:i A') }}</td><td>{{ $h['text'] }}</td><td class="text-nowrap">{{ $h['by'] }}</td></tr>
                    @empty<tr><td class="text-muted">No records found</td></tr>@endforelse
                </tbody></table>
            </div></div></div>
        @endforeach
    </div>
</div></div>

@foreach ($modals as $m)
    <div class="modal fade" id="m-{{ $m['id'] }}" tabindex="-1" aria-labelledby="t-{{ $m['id'] }}" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="POST" action="{{ $m['action'] }}">
        @csrf
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}"><input type="hidden" name="_modal" value="{{ $m['id'] }}">
        @foreach ($m['hidden'] ?? [] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="modal-header"><h5 class="modal-title" id="t-{{ $m['id'] }}">{{ $m['title'] }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body px-3">
            @isset($m['facts'])<table class="table table-sm">@foreach ($m['facts'] as $l => $v)@continue($v === null || $v === '')<tr><td class="text-muted">{{ $l }}</td><td>{{ $v }}</td></tr>@endforeach</table>@endisset
            @isset($m['text'])<p>{{ $m['text'] }}</p>@endisset
            @foreach ($m['fields'] as $name => $x)<div class="mb-2">@include('crm.accounts.module._field', ['prefix' => $m['id']])</div>@endforeach
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-{{ ($m['danger'] ?? false) ? 'danger' : 'primary' }}">{{ $m['submit'] }}</button></div>
    </form></div></div>
@endforeach
@endsection

@section('scripts')
<script>
    // Open the form asked for by the list ("Record Payment"), or the one that had a mistake.
    (function () {
        const wanted = @json($errors->any() ? old('_modal') : request('open'));
        const box = typeof wanted === 'string' && /^[a-z]+$/.test(wanted) ? document.getElementById('m-' + wanted) : null;
        if (box) new bootstrap.Modal(box).show();
        document.querySelectorAll('.modal form, form.modal-content').forEach(f => f.addEventListener('submit', () => f.querySelectorAll('.modal-footer button').forEach(b => b.disabled = true)));
    })();
</script>
@endsection
