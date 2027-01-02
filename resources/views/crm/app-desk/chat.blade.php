@extends('crm.layouts.master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3"><h4 class="fs-18 fw-semibold m-0">{{ $chat->subject }} · {{ $chat->customer?->first_name }} {{ $chat->customer?->last_name }}</h4></div>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="card"><div class="card-body">
            <div style="max-height:55vh;overflow:auto" id="chat-log">
                @forelse ($messages as $m)
                    <div class="mb-2 {{ $m['sender_type'] === 'staff' ? 'text-end' : '' }}">
                        <div class="d-inline-block p-2 rounded {{ $m['sender_type'] === 'staff' ? 'bg-primary text-white' : 'bg-light' }}" style="max-width:75%;white-space:pre-line">{{ $m['message'] }}</div>
                        <div class="small text-muted">{{ $m['sender_name'] }} · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->format('d M, h:i A') }}</div>
                    </div>
                @empty
                    <p class="text-muted">No messages yet.</p>
                @endforelse
            </div>
            <form method="POST" action="{{ route('app-desk.chats.reply', $chat) }}" class="d-flex gap-2 mt-3">
                @csrf
                <input type="text" name="message" class="form-control" placeholder="Write a reply" maxlength="2000" required autofocus>
                <button class="btn btn-primary">Send</button>
            </form>
            <a href="{{ route('app-desk.chats.index') }}" class="btn btn-link px-0">Back to chats</a> ·
            <a href="{{ route('app-desk.chats.show', $chat) }}">Refresh</a>
        </div></div>
        <script>var log = document.getElementById('chat-log'); log.scrollTop = log.scrollHeight;</script>
    </div>
</div>
@endsection
