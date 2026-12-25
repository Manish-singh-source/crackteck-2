@if ($errors->any())
    <div class="alert alert-danger">@foreach ($errors->unique() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
@if ($needsBranch ?? false)
    <div class="alert alert-warning">Your account has no branch yet, so no records are shown. Ask the Super Admin to set your branch in Accounts &gt; Dashboard &gt; Branch Setup.</div>
@endif
