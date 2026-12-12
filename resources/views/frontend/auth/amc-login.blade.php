@extends('frontend/layout/master')

@section('main-content')
    <section class="tf-sp-2">
        <div class="container" style="max-width: 520px;">
            <div class="my-account-content account-dashboard">
                <h4 class="fw-semibold mb-3">AMC Customer Login</h4>
                <p class="text-muted mb-4">Login to view your AMC plan, products, visits and support details.</p>

                @if ($errors->any())
                    <div class="alert alert-danger">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('amc-login.post') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button type="submit" class="tf-btn w-100">
                        <span class="text-white">Login & View AMC</span>
                    </button>
                </form>
            </div>
        </div>
    </section>
@endsection
