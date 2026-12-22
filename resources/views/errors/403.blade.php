<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 | Access Denied</title>
    <link rel="shortcut icon" href="{{ asset('assets/images/favicon.png') }}">
    <style>
        body { margin: 0; background-color: rgb(58, 58, 58); font-family: sans-serif; }
        .container { display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; min-height: 100vh; color: whitesmoke; padding: 0 20px; }
        h1 { font-size: 7rem; margin: 0; }
        p { font-size: 1.4rem; margin: 16px 0; }
        small { color: #bbb; display: block; margin-bottom: 24px; }
        .actions { display: flex; gap: 12px; }
        a, button { padding: 10px 20px; border-radius: 10px; background-color: whitesmoke; color: #333; text-decoration: none; border: 0; font-size: 1rem; cursor: pointer; }
    </style>
</head>

<body>
    <div class="container">
        <h1>403</h1>
        <div><img src="{{ asset('assets/images/logo-light.png') }}" alt=""></div>
        <p>You don't have permission to open this page.</p>
        @if (!empty($permission))
            <small>Required permission: <strong>{{ $permission }}</strong>. Ask an administrator to add it to your role.</small>
        @endif
        <div class="actions">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/demo/crm/index') }}">Go Back</a>
            @auth('staff_web')
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Logout</button>
                </form>
            @endauth
        </div>
    </div>
</body>

</html>
