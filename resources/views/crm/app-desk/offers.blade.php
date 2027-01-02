@extends('crm.layouts.master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3"><h4 class="fs-18 fw-semibold m-0">App Offers</h4></div>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="card" style="max-width:640px"><div class="card-body">
            <p class="text-muted">Sends a notification to all {{ $customers }} customer(s): in the app's notification list and as a push message.</p>
            <form method="POST" action="{{ route('app-desk.offers.send') }}" onsubmit="return confirm('Send this offer to every customer?')">
                @csrf
                <input type="text" name="title" class="form-control mb-2" placeholder="Title" maxlength="100" required value="{{ old('title') }}">
                <textarea name="message" class="form-control mb-2" rows="4" placeholder="Offer details" maxlength="500" required>{{ old('message') }}</textarea>
                <button class="btn btn-primary">Send offer</button>
            </form>
        </div></div>
    </div>
</div>
@endsection
