@php
    $activeTab = $activeTab ?? '';
    $navLinks = [
        ['route' => 'my-account', 'label' => 'Dashboard', 'key' => 'dashboard'],
        ['route' => 'my-account-orders', 'label' => 'Orders', 'key' => 'orders'],
        ['route' => 'my-account-address', 'label' => 'Address', 'key' => 'address'],
        ['route' => 'my-account-edit', 'label' => 'Account Details', 'key' => 'edit'],
        ['route' => 'my-account-password', 'label' => 'Change Password', 'key' => 'password'],
        ['route' => 'my-account-services', 'label' => 'My Services', 'key' => 'services'],
        ['route' => 'my-account-amc', 'label' => 'AMC', 'key' => 'amc'],
        ['route' => 'my-account-warranty', 'label' => 'Warranty', 'key' => 'warranty'],
        ['route' => 'my-account-quotations', 'label' => 'Quotations', 'key' => 'quotations'],
        ['route' => 'my-account-ticket', 'label' => 'Support Ticket', 'key' => 'ticket'],
        ['route' => 'wishlist', 'label' => 'Wishlist', 'key' => 'wishlist'],
    ];
@endphp
<div class="d-lg-none mb-3">
    <div class="d-flex flex-nowrap overflow-auto gap-2 pb-2">
        @foreach ($navLinks as $item)
            <a href="{{ route($item['route']) }}"
               class="btn btn-sm text-nowrap {{ $activeTab === $item['key'] ? 'btn-danger text-white' : 'btn-outline-secondary' }}">
                {{ $item['label'] }}
            </a>
        @endforeach
        @if (Auth::guard('customer_web')->check())
            <form method="POST" action="{{ route('frontend.logout') }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Logout</button>
            </form>
        @endif
    </div>
</div>
