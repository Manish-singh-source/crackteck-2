@php($A = \App\Http\Controllers\Accounts\AccountsController::class)
@php($show = fn ($k, $v) => is_string($v) ? ($v === '' ? '—' : $v) : (in_array($k, $countKeys, true) ? $v : $A::money($v)))
@php($numeric = fn ($k) => array_key_exists($k, $totals) || $k === 'taxable')
<table class="table table-sm table-striped align-middle mb-0">
    <thead><tr>@foreach ($columns as $label => $k)<th class="{{ $numeric($k) ? 'text-end' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($rows as $row)<tr>@foreach ($columns as $k)<td class="{{ $numeric($k) ? 'text-end' : '' }}">{{ $show($k, $row[$k]) }}</td>@endforeach</tr>
        @empty<tr><td colspan="{{ count($columns) }}" class="text-center text-muted">No records found</td></tr>@endforelse
    </tbody>
    @if ($rows->isNotEmpty())<tfoot><tr class="fw-bold">@foreach (array_values($columns) as $n => $k)<td class="{{ $numeric($k) ? 'text-end' : '' }}">{{ $n === 0 ? 'Total' : (isset($totals[$k]) ? $show($k, $totals[$k]) : '') }}</td>@endforeach</tr></tfoot>@endif
</table>
