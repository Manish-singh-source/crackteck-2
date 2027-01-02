@extends('crm.layouts.master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3"><h4 class="fs-18 fw-semibold m-0">App Chats</h4></div>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="card"><div class="card-body table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Customer</th><th>Chat</th><th>Unread</th><th>Last message</th><th></th></tr></thead>
                <tbody>
                @forelse ($chats as $chat)
                    <tr>
                        <td>{{ $chat->customer?->first_name }} {{ $chat->customer?->last_name }}<div class="small text-muted">{{ $chat->customer?->phone }}</div></td>
                        <td>{{ $chat->subject }}</td>
                        <td>@if ($chat->unread)<span class="badge bg-danger">{{ $chat->unread }}</span>@endif</td>
                        <td>{{ $chat->last_message_at?->format('d M Y, h:i A') }}</td>
                        <td><a class="btn btn-sm btn-light" href="{{ route('app-desk.chats.show', $chat) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No chats yet.</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $chats->links() }}
        </div></div>
    </div>
</div>
@endsection
