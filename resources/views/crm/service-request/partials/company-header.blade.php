{{-- Company block at the top of printed documents (job sheet, pickup slip). Details come from config/company.php --}}
@php $company = config('company'); @endphp
<style>
    .company { font-size: 12px; line-height: 1.5; max-width: 60%; }
    .company img { height: 44px; width: auto; display: block; margin: 0 0 6px -27px; } /* the image has blank space on its left */
</style>
<div class="company">
    @if (is_file(public_path($company['logo'])))<img src="{{ asset($company['logo']) }}" alt="{{ $company['name'] }}">@endif
    <strong>{{ $company['name'] }}</strong><br>
    @if ($company['address']){{ $company['address'] }}<br>@endif
    {{ implode(' | ', array_filter([$company['phone'], $company['email']])) }}
    @if ($company['gstin'])<br><strong>GSTIN:</strong> {{ $company['gstin'] }}@endif
</div>
