<style>
    .app-wrapper {
        padding: 1rem;
        background-color: #ffffff;
        border-radius: 0rem;
        cursor: pointer;
    }

    .border-end {
        border-right: var(--bs-border-width) var(--bs-border-style) var(--bs-border-color) !important;
    }
</style>
<!-- Topbar Start -->
<div class="topbar-custom">
    <div class="container-fluid">
        <div class="d-flex justify-content-between">
            <ul class="list-unstyled topnav-menu mb-0 d-flex align-items-center gap-2">
                <li>
                    <button class="button-toggle-menu nav-link">
                        <i data-feather="menu" class="noti-icon"></i>
                    </button>
                </li>

                @canpanel('E-commerce')

                <li class="px-2 py-1 rounded-lg">
                    <h5 class="mb-0">
                        <a class='tp-link' href="{{ route('e-commerce/index') }}">
                            <i class="fas fa-shopping-cart"></i>
                            <!-- <img width="" height="20" src="https://img.icons8.com/ios/50/1A1A1A/e-commerce.png" alt="e-commerce" /> -->
                            <span class="d-none d-md-inline-flex ps-1"> E-commerce </span>
                        </a>
                    </h5>
                </li>

                @endcanpanel

                @canpanel('CRM')

                <li class="px-2 py-1 rounded-lg">
                    <h5 class="mb-0">
                        <a class='tp-link' href="{{ route('crm/index') }}">
                            <i class="fas fa-users"></i>
                            <!-- <img width="" height="20" src="https://img.icons8.com/external-outline-design-circle/66/1A1A1A/external-Crm-customer-service-outline-design-circle.png" alt="external-Crm-customer-service-outline-design-circle" /> -->
                            <span class="d-none d-md-inline-flex ps-1"> CRM </span>
                        </a>
                    </h5>
                </li>

                @endcanpanel

                @canpanel('Warehouse')

                <li class="px-2 py-1 rounded-lg">
                    <h5 class="mb-0">
                        <a class='tp-link' href="{{ route('warehouse/index') }}">
                            <i class="fas fa-warehouse"></i>
                            <!-- <img width="" height="20" src="https://img.icons8.com/ios/50/1A1A1A/warehouse-1.png" alt="warehouse-1" /> -->
                            <span class="d-none d-md-inline-flex ps-1"> Warehouse </span>
                        </a>
                    </h5>
                </li>

                @endcanpanel
            </ul>

            <ul class="list-unstyled topnav-menu mb-0 d-flex align-items-center">
                {{-- <li class="d-none d-lg-block">
                    <form class="app-search d-none d-xxl-block me-auto">
                        <div class="position-relative topbar-search">
                            <input type="text" class="form-control ps-4" placeholder="Search..." />
                            <i
                                class="mdi mdi-magnify fs-16 position-absolute text-muted top-50 translate-middle-y ms-2"></i>
                        </div>
                    </form>
                </li> --}}

                <!-- Button Trigger Customizer Offcanvas -->
                {{-- <li class="d-none d-sm-flex">
                    <button type="button" class="btn nav-link" data-toggle="fullscreen">
                        <i data-feather="maximize" class="align-middle fullscreen noti-icon"></i>
                    </button>
                </li> --}}

                <!-- Light/Dark Mode Button Themes -->
                {{-- <li class="d-none d-sm-flex">
                    <button type="button" class="btn nav-link" id="light-dark-mode">
                        <i data-feather="moon" class="align-middle dark-mode"></i>
                        <i data-feather="sun" class="align-middle light-mode"></i>
                    </button>
                </li> --}}

                {{-- <li class="d-none d-sm-flex nav-item dropdown">
                    <a class="nav-link text-dark dropdown-toggle dropdown-toggle-nocaret show"
                        data-bs-auto-close="outside" data-bs-toggle="dropdown" href="javascript:;" aria-expanded="true">
                        <i data-feather="grid" class="align-middle dots-grid"></i>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end dropdown-apps shadow-lg p-3 " data-bs-popper="static">
                        <div class="border rounded-4 overflow-hidden">
                            <div class="row row-cols-3 g-0 border-bottom" style="flex-wrap: nowrap;">
                                <div class="col border-end">
                                    <div class="app-wrapper d-flex flex-column gap-2 text-center">
                                        <div class="app-icon">
                                            <img src="https://codervent.com/maxton/demo/vertical-menu/assets/images/apps/01.png"
                                                width="36" alt="">
                                        </div>
                                        <div class="app-name">
                                            <p class="mb-0">Gmail</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col border-end">
                                    <div class="app-wrapper d-flex flex-column gap-2 text-center">
                                        <div class="app-icon">
                                            <img src="https://codervent.com/maxton/demo/vertical-menu/assets/images/apps/02.png"
                                                width="36" alt="">
                                        </div>
                                        <div class="app-name">
                                            <p class="mb-0">Skype</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="app-wrapper d-flex flex-column gap-2 text-center">
                                        <div class="app-icon">
                                            <img src="https://codervent.com/maxton/demo/vertical-menu/assets/images/apps/03.png"
                                                width="36" alt="">
                                        </div>
                                        <div class="app-name">
                                            <p class="mb-0">Slack</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row row-cols-3 g-0 border-bottom" style="flex-wrap: nowrap;">
                                <div class="col border-end">
                                    <div class="app-wrapper d-flex flex-column gap-2 text-center">
                                        <div class="app-icon">
                                            <img src="https://codervent.com/maxton/demo/vertical-menu/assets/images/apps/01.png"
                                                width="36" alt="">
                                        </div>
                                        <div class="app-name">
                                            <p class="mb-0">Gmail</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col border-end">
                                    <div class="app-wrapper d-flex flex-column gap-2 text-center">
                                        <div class="app-icon">
                                            <img src="https://codervent.com/maxton/demo/vertical-menu/assets/images/apps/02.png"
                                                width="36" alt="">
                                        </div>
                                        <div class="app-name">
                                            <p class="mb-0">Skype</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="app-wrapper d-flex flex-column gap-2 text-center">
                                        <div class="app-icon">
                                            <img src="https://codervent.com/maxton/demo/vertical-menu/assets/images/apps/03.png"
                                                width="36" alt="">
                                        </div>
                                        <div class="app-name">
                                            <p class="mb-0">Slack</p>
                                        </div>
                                    </div>
                                </div>
                            </div>


                        </div>
                    </div>
                </li> --}}

                <li class="dropdown notification-list topbar-dropdown">
                    <a class="nav-link dropdown-toggle arrow-none" data-bs-toggle="dropdown" href="#" role="button" aria-haspopup="false" aria-expanded="false" aria-label="Notifications">
                        <i data-feather="bell" class="noti-icon"></i>
                        <span id="crm-notification-badge" class="noti-icon-badge d-none"></span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end dropdown-lg p-0" id="crm-notification-menu">
                        <div class="p-2 border-bottom d-flex justify-content-between align-items-center">
                            <h6 class="m-0">Notifications</h6>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-link p-0" id="crm-enable-push">Enable alerts</button>
                                <button type="button" class="btn btn-sm btn-link p-0" id="crm-read-all">Mark all read</button>
                                <button type="button" class="btn btn-sm btn-link text-danger p-0" id="crm-clear-all">Clear all</button>
                            </div>
                        </div>
                        <div id="crm-notification-list" style="max-height: 360px; overflow-y: auto;">
                            <div class="p-3 text-muted small">Loading notifications…</div>
                        </div>
                    </div>
                </li>

                <!-- User Dropdown -->
                <li class="dropdown notification-list topbar-dropdown">
                    <a class="nav-link dropdown-toggle nav-user me-0" data-bs-toggle="dropdown" href="#"
                        role="button" aria-haspopup="false" aria-expanded="false">
                        @php
                            $topbarAvatar = Auth::guard('staff_web')->user()?->avatar;
                            $topbarAvatarUrl = $topbarAvatar
                                ? (\Illuminate\Support\Str::startsWith($topbarAvatar, ['http://', 'https://']) ? $topbarAvatar : asset($topbarAvatar))
                                : asset('assets/images/users/user-13.jpg');
                        @endphp
                        <img src="{{ $topbarAvatarUrl }}" alt="user-image"
                            class="rounded-circle" />
                        <span class="d-none d-sm-inline-block pro-user-name ms-1">{{ (Auth::guard('staff_web')->user()?->first_name ?? 'Guest') . (Auth::guard('staff_web')->user()?->last_name ? ' ' . Auth::guard('staff_web')->user()->last_name : '') }} <i
                                class="mdi mdi-chevron-down"></i></span>    
                    </a>
                    <div class="dropdown-menu dropdown-menu-end profile-dropdown">
                        <!-- item-->
                        <div class="dropdown-header noti-title">
                            <h6 class="text-overflow m-0">Welcome !</h6>
                        </div>

                        <!-- item-->
                        <a class='dropdown-item notify-item' href='{{ route('profile') }}'>
                            <i class="mdi mdi-account-circle-outline fs-16 align-middle"></i>
                            <span>My Account</span>
                        </a>

                        <div class="dropdown-divider"></div>

                        <!-- item-->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class='dropdown-item notify-item' type="submit"> <i class="mdi mdi-location-exit fs-16 align-middle"></i> Logout</button>
                        </form>
                        {{-- <a class='dropdown-item notify-item' href="{{ route('login') }}">
                            <i class="mdi mdi-location-exit fs-16 align-middle"></i>
                            <span>Logout</span>
                        </a> --}}
                    </div>
                </li>
            </ul>
        </div>
    </div>
</div>
<!-- end Topbar -->
