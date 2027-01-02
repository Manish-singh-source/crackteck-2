<div class="app-sidebar-menu">
    <div class="h-100" data-simplebar>

        <!--- Sidemenu -->
        <div id="sidebar-menu">

            <div class="logo-box">
                <a class='logo logo-light' href="{{ route('crm/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/favicon.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-dark.png') }}" alt="">
                    </span>
                </a>
                <a class='logo logo-dark' href="{{ route('crm/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/favicon.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-dark.png') }}" alt="">
                    </span>
                </a>
            </div>

            <ul id="side-menu">

                <li>
                    <a class='tp-link' href="{{ route('attendance.mine') }}">
                        <i class="fas fa-user-clock"></i>
                        <span class="ps-1"> My Attendance </span>
                    </a>
                </li>

                @canroute('staff.index', 'roles.index', 'permission.index', 'attendance.index', 'attendance.report', 'accounts.dashboard', 'accounts.invoices.index', 'accounts.purchases.index', 'accounts.receipts.index', 'accounts.expenses.index', 'accounts.outstanding.index', 'accounts.reports.index', 'customer.index', 'complaints.index', 'customer-feedback.index')
                <li class="menu-title">Access Control</li>
                @endcanroute

                @canroute('staff.index', 'roles.index', 'permission.index', 'attendance.index', 'attendance.report')
                <li>
                    <a href="#accesscontrol" data-bs-toggle="collapse">
                        <i class="fas fa-user-shield"></i>
                        <span class="ps-1"> Access Control </span>
                        <span class="menu-arrow"></span>
                    </a>
                    <div class="collapse" id="accesscontrol">
                        <ul class="nav-second-level">
                            @canroute('staff.index')
                            <li>
                                <a class='tp-link' href="{{ route('staff.index') }}">Staff</a>
                            </li>
                            @endcanroute
                            @canroute('roles.index')
                            <li>
                                <a class='tp-link' href="{{ route('roles.index') }}">Roles</a>
                            </li>
                            @endcanroute
                            @canroute('permission.index')
                            <li>
                                <a class='tp-link' href="{{ route('permission.index') }}">Permission</a>
                            </li>
                            @endcanroute
                            @canroute('attendance.index')
                            <li>
                                <a class='tp-link' href="{{ route('attendance.index') }}">Attendance</a>
                            </li>
                            @endcanroute
                            @canroute('attendance.report')
                            <li>
                                <a class='tp-link' href="{{ route('attendance.report') }}">Attendance Report</a>
                            </li>
                            @endcanroute
                        </ul>
                    </div>
                </li>
                @endcanroute

                @canroute('accounts.dashboard', 'accounts.invoices.index', 'accounts.purchases.index', 'accounts.receipts.index', 'accounts.expenses.index', 'accounts.outstanding.index', 'accounts.reports.index', 'revenue')
                <li>
                    <a href="#sidebarBaseui" data-bs-toggle="collapse">
                        <i class="fas fa-file-alt"></i>
                        <span class="ps-1"> Accounts </span>
                        <span class="menu-arrow"></span>
                    </a>
                    <div class="collapse" id="sidebarBaseui">
                        <ul class="nav-second-level">
                            @canroute('accounts.dashboard')
                            <li>
                                <a class='tp-link' href="{{ route('accounts.dashboard') }}">Dashboard</a>
                            </li>
                            @endcanroute
                            @canroute('accounts.invoices.index')
                            <li>
                                <a class='tp-link' href="{{ route('accounts.invoices.index') }}">Sales &amp; Invoices</a>
                            </li>
                            @endcanroute
                            @canroute('accounts.purchases.index')
                            <li>
                                <a class='tp-link' href="{{ route('accounts.purchases.index') }}">Purchases &amp; Vendor Payments</a>
                            </li>
                            @endcanroute
                            @canroute('accounts.receipts.index')
                            <li>
                                <a class='tp-link' href="{{ route('accounts.receipts.index') }}">Receipts &amp; Collections</a>
                            </li>
                            @endcanroute
                            @canroute('accounts.expenses.index')
                            <li>
                                <a class='tp-link' href="{{ route('accounts.expenses.index') }}">Expenses &amp; Staff Payouts</a>
                            </li>
                            @endcanroute
                            @canroute('accounts.outstanding.index')
                            <li>
                                <a class='tp-link' href="{{ route('accounts.outstanding.index') }}">Outstanding</a>
                            </li>
                            @endcanroute
                            @canroute('accounts.reports.index')
                            <li>
                                <a class='tp-link' href="{{ route('accounts.reports.index') }}">Reports</a>
                            </li>
                            @endcanroute
                            @canroute('revenue')
                            <li>
                                <a class='tp-link' href="{{ route('revenue') }}">Revenue</a>
                            </li>
                            @endcanroute
                        </ul>
                    </div>
                </li>
                @endcanroute

                {{-- @can('Customer List') --}}
                @canroute('customer.index', 'complaints.index', 'customer-feedback.index')
                <li>
                    <a href="#customerManagement" data-bs-toggle="collapse">
                        <i class="fas fa-users"></i>
                        <span class="ps-1"> Customer Management </span>
                        <span class="menu-arrow"></span>
                    </a>
                    <div class="collapse" id="customerManagement">
                        <ul class="nav-second-level">
                            @canroute('customer.index')
                            <li>
                                <a class='tp-link' href="{{ route('customer.index') }}">Customers</a>
                            </li>
                            @endcanroute
                            @canroute('complaints.index')
                            <li>
                                <a class='tp-link' href="{{ route('complaints.index') }}">Complaints</a>
                            </li>
                            @endcanroute
                            @canroute('customer-feedback.index')
                            <li>
                                <a class='tp-link' href="{{ route('customer-feedback.index') }}">Feedback</a>
                            </li>
                            @endcanroute
                        </ul>
                    </div>
                </li>
                @endcanroute
                {{-- @endcan --}}

                {{-- @can('Engineer List') --}}
                {{-- <li>
                    <a class='tp-link' href="{{ route('engineers.index') }}">
                        <!-- <i data-feather="columns"></i> -->
                        <i class="fas fa-user-cog"></i>
                        <span class="ps-1"> Engineers </span>
                    </a>
                </li> --}}
                {{-- @endcan --}}

                {{-- @can('Delivery Man List') --}}
                {{-- <li>
                    <a class='tp-link' href="{{ route('delivery-man.index') }}">
                        <!-- <i data-feather="columns"></i> -->
                        <i class="fas fa-shipping-fast"></i>
                        <span class="ps-1"> Delivery Man </span>
                    </a>
                </li> --}}
                {{-- @endcan --}}

                @canroute('delivery.order')
                <li>
                    <a class='tp-link' href="{{ route('delivery.order') }}">
                        <i class="fas fa-shipping-fast"></i>
                        <span class="ps-1"> Delivery Board </span>
                    </a>
                </li>
                @endcanroute

                {{-- Round 5: field & control --}}
                @canroute('delivery.failed-report')
                <li>
                    <a class='tp-link' href="{{ route('delivery.failed-report') }}">
                        <i class="fas fa-truck-loading"></i>
                        <span class="ps-1"> Failed Deliveries </span>
                    </a>
                </li>
                @endcanroute
                @canroute('staff-tracking.index')
                <li>
                    <a class='tp-link' href="{{ route('staff-tracking.index') }}">
                        <i class="fas fa-map-marked-alt"></i>
                        <span class="ps-1"> Field Staff Tracking </span>
                    </a>
                </li>
                @endcanroute
                @canroute('alerts.index')
                <li>
                    <a class='tp-link' href="{{ route('alerts.index') }}">
                        <i class="fas fa-bell"></i>
                        <span class="ps-1"> Alerts Center </span>
                    </a>
                </li>
                @endcanroute
                @canroute('handovers.index')
                <li>
                    <a class='tp-link' href="{{ route('handovers.index') }}">
                        <i class="fas fa-handshake"></i>
                        <span class="ps-1"> Sales Handovers </span>
                    </a>
                </li>
                @endcanroute
                @canroute('customer-credit.index')
                <li>
                    <a class='tp-link' href="{{ route('customer-credit.index') }}">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span class="ps-1"> Credit Control </span>
                    </a>
                </li>
                @endcanroute
                @canroute('amc-invoices.index')
                <li>
                    <a class='tp-link' href="{{ route('amc-invoices.index') }}">
                        <i class="fas fa-file-invoice"></i>
                        <span class="ps-1"> AMC Invoices </span>
                    </a>
                </li>
                @endcanroute
                @canroute('assets.index')
                <li>
                    <a class='tp-link' href="{{ route('assets.index') }}">
                        <i class="fas fa-laptop-house"></i>
                        <span class="ps-1"> Asset Register </span>
                    </a>
                </li>
                @endcanroute
                @canroute('penalties.index')
                <li>
                    <a class='tp-link' href="{{ route('penalties.index') }}">
                        <i class="fas fa-gavel"></i>
                        <span class="ps-1"> Penalties </span>
                    </a>
                </li>
                @endcanroute
                @canroute('access-restrictions.index')
                <li>
                    <a class='tp-link' href="{{ route('access-restrictions.index') }}">
                        <i class="fas fa-user-shield"></i>
                        <span class="ps-1"> Access Restrictions </span>
                    </a>
                </li>
                @endcanroute

                {{-- <li>
                    <a class='tp-link' href="{{ route('sales-person.index') }}">
                        <i class="fas fa-user-tie"></i>
                        <span class="ps-1"> Sales Person </span>
                    </a>
                </li> --}}

                @canroute('sales-reports.index', 'lead-conversion-report.index', 'operations-reports.index', 'financial-reports.index', 'sales-commissions.index', 'tax-report.index', 'amc-reports.index', 'rating-report.index', 'stock-report.index', 'low-stock-alert', 'kyc-log')
                <li class="menu-title mt-2">Reports &amp; Analytics</li>
                @endcanroute

                @canroute('sales-reports.index')
                <li>
                    <a class='tp-link' href="{{ route('sales-reports.index') }}">
                        <i class="fas fa-chart-line"></i>
                        <span class="ps-1"> Sales Report </span>
                    </a>
                </li>
                @endcanroute
                @canroute('lead-conversion-report.index')
                <li>
                    <a class='tp-link' href="{{ route('lead-conversion-report.index') }}">
                        <i class="fas fa-filter"></i>
                        <span class="ps-1"> Lead Conversion Report </span>
                    </a>
                </li>
                @endcanroute
                @canroute('operations-reports.index')
                <li>
                    <a class='tp-link' href="{{ route('operations-reports.index') }}">
                        <i class="fas fa-clipboard-list"></i>
                        <span class="ps-1"> Operations Reports </span>
                    </a>
                </li>
                @endcanroute
                @canroute('sales-commissions.index')
                <li>
                    <a class='tp-link' href="{{ route('sales-reports.index') }}">
                        <i class="fas fa-user-tie"></i>
                        <span class="ps-1"> Salesperson Performance </span>
                    </a>
                </li>
                @endcanroute
                @canroute('sales-commissions.index')
                <li>
                    <a class='tp-link' href="{{ route('sales-commissions.index') }}">
                        <i class="fas fa-percent"></i>
                        <span class="ps-1"> Sales Commissions </span>
                    </a>
                </li>
                @endcanroute
                @canroute('financial-reports.index')
                <li>
                    <a class='tp-link' href="{{ route('financial-reports.index') }}">
                        <i class="fas fa-balance-scale"></i>
                        <span class="ps-1"> Financial Reports </span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock-report.index')
                <li>
                    <a class='tp-link' href="{{ route('stock-report.index') }}">
                        <i class="fas fa-file-alt"></i>
                        <span class="ps-1"> Stock Reports </span>
                    </a>
                </li>
                @endcanroute
                @canroute('low-stock-alert')
                <li>
                    <a class='tp-link' href="{{ route('low-stock-alert') }}">
                        <i class="fas fa-file-alt"></i>
                        <span class="ps-1"> Low Stock Reports </span>
                    </a>
                </li>
                @endcanroute
                @canroute('kyc-log')
                <li>
                    <a class='tp-link' href="{{ route('kyc-log') }}">
                        <i class="fas fa-file-alt"></i>
                        <span class="ps-1"> KYC Log </span>
                    </a>
                </li>
                @endcanroute
                @canroute('tax-report.index')
                <li>
                    <a class='tp-link' href="{{ route('tax-report.index') }}">
                        <i class="fas fa-percentage"></i>
                        <span class="ps-1"> Tax Report (GST) </span>
                    </a>
                </li>
                @endcanroute
                @canroute('amc-reports.index')
                <li>
                    <a class='tp-link' href="{{ route('amc-reports.index') }}">
                        <i class="fas fa-file-contract"></i>
                        <span class="ps-1"> AMC Reports </span>
                    </a>
                </li>
                @endcanroute
                @canroute('rating-report.index')
                <li>
                    <a class='tp-link' href="{{ route('rating-report.index') }}">
                        <i class="fas fa-star-half-alt"></i>
                        <span class="ps-1"> Customer Rating Report </span>
                    </a>
                </li>
                @endcanroute

                @canroute('leads.index', 'follow-up.index', 'meets.index', 'quotation.index', 'audit.index')
                <li class="menu-title mt-2">Sales &amp; Lead Management</li>
                @endcanroute

                @canroute('leads.index')
                <li>
                    <a class='tp-link' href="{{ route('leads.index') }}">
                        <i class="fas fa-user-plus"></i>
                        <span class="ps-1"> Leads </span>
                    </a>
                </li>
                @endcanroute
                @canroute('follow-up.index')
                <li>
                    <a class='tp-link' href="{{ route('follow-up.index') }}">
                        <i class="fas fa-calendar-check"></i>
                        <span class="ps-1">Follow-Up</span>
                    </a>
                </li>
                @endcanroute
                @canroute('meets.index')
                <li>
                    <a class='tp-link' href="{{ route('meets.index') }}">
                        <i class="fas fa-handshake"></i>
                        <span class="ps-1"> Meets </span>
                    </a>
                </li>
                @endcanroute
                @canroute('quotation.index')
                <li>
                    <a class='tp-link' href="{{ route('quotation.index') }}">
                        <i class="fas fa-file-invoice"></i>
                        <span class="ps-1"> Quotations </span>
                    </a>
                </li>
                @endcanroute
                @canroute('audit.index')
                <li>
                    <a class='tp-link' href="{{ route('audit.index') }}">
                        <i class="fas fa-clipboard-list"></i>
                        <span class="ps-1"> Audits </span>
                    </a>
                </li>
                @endcanroute

                @canroute('amc-plans.index', 'covered-items.index', 'device-specific-diagnosis.index')
                <li class="menu-title mt-2">Operation Managers</li>
                @endcanroute

                @canroute('amc-plans.index')
                <li>
                    <a class='tp-link' href="{{ route('amc-plans.index') }}">
                        <i class="fas fa-project-diagram"></i>

                        <span class="ps-1"> AMC Plans </span>
                    </a>
                </li>
                @endcanroute
                @canroute('covered-items.index')
                <li>
                    <a class='tp-link' href="{{ route('covered-items.index') }}">
                        <i class="fas fa-project-diagram"></i>

                        <span class="ps-1">Covered Items </span>
                    </a>
                </li>
                @endcanroute
                
                @canroute('device-specific-diagnosis.index')
                <li>
                    <a class='tp-link' href="{{ route('device-specific-diagnosis.index') }}">
                        <i class="fas fa-project-diagram"></i>

                        <span class="ps-1">Device Specific Diagnosis </span>
                    </a>
                </li>
                @endcanroute

                @canroute('amcs-lists.index', 'service-request.index', 'track-request.index', 'case-transfer.index', 'case-closure.index', 'call-logs.index', 'activity-logs.index', 'pincodes.index', 'pickup-requests.index')
                <li class="menu-title mt-2">Services</li>
                @endcanroute
                @canroute('amcs-lists.index')
                <li>
                    <a class='tp-link' href="{{ route('amcs-lists.index') }}">
                        <i class="fas fa-clipboard-list"></i>
                        <span class="ps-1"> AMCs </span>
                        <span data-unread-amcs class="badge bg-danger rounded-pill ms-auto {{ $unreadAmcCount ? '' : 'd-none' }}" aria-label="Unread AMCs">{{ $unreadAmcCount }}</span>
                    </a>
                </li>
                @endcanroute
                @canroute('amc-services.index')
                <li>
                    <a class='tp-link' href="{{ route('amc-services.index') }}">
                        <i class="fas fa-calendar-check"></i>
                        <span class="ps-1"> AMC Visits </span>
                    </a>
                </li>
                @endcanroute

                @canroute('service-request.index')
                <li>
                    <a class='tp-link' href="{{ route('service-request.index') }}">
                        <i class="fas fa-clipboard-list"></i>
                        <span class="ps-1"> Service Requests </span>
                    </a>
                </li>
                @endcanroute

                @canroute('track-request.index')
                <li>
                    <a class='tp-link' href="{{ route('track-request.index') }}">
                        <i class="fas fa-location-arrow"></i>

                        <span class="ps-1"> Track Request </span>
                    </a>
                </li>
                @endcanroute

                @canroute('case-transfer.index')
                <li>
                    <a class='tp-link' href="{{ route('case-transfer.index') }}">
                        <i class="fas fa-exchange-alt"></i>
                        <span class="ps-1"> Case Transfer </span>
                    </a>
                </li>
                @endcanroute

                @canroute('case-closure.index')
                <li>
                    <a class='tp-link' href="{{ route('case-closure.index') }}">
                        <i class="fas fa-ban"></i>
                        <span class="ps-1"> Cancel / Close Cases </span>
                    </a>
                </li>
                @endcanroute

                @canroute('call-logs.index')
                <li>
                    <a class='tp-link' href="{{ route('call-logs.index') }}">
                        <i class="fas fa-comments"></i>

                        <span class="ps-1"> Chat Logs </span>
                    </a>
                </li>
                @endcanroute

                @canroute('activity-logs.index')
                <li>
                    <a class='tp-link' href="{{ route('activity-logs.index') }}">
                        <i class="fas fa-stream"></i>

                        <span class="ps-1"> Activity Logs </span>
                    </a>
                </li>
                @endcanroute

                @canroute('pincodes.index')
                <li>
                    <a class='tp-link' href="{{ route('pincodes.index') }}">
                        <i class="fas fa-globe-asia"></i>
                        <span> Manage Pincodes </span>
                    </a>
                </li>
                @endcanroute
                @canroute('pickup-requests.index')
                <li>
                    <a class='tp-link' href="{{ route('pickup-requests.index') }}">
                        <i class="fas fa-truck"></i>
                        <span> Pickup Request </span>
                    </a>
                </li>
                @endcanroute
                @canroute('assigned-jobs.index', 'field-issues.index')
                <li class="menu-title mt-2">Remote Support</li>
                @endcanroute
                {{-- 
                <li>
                    <a class='tp-link' href="{{ route('jobs.index') }}">
                        <i class="fas fa-briefcase"></i>
                        <span class="ps-1"> Jobs</span>
                    </a>
                </li> 
                --}}
                @canroute('assigned-jobs.index')
                <li>
                    <a class='tp-link' href="{{ route('assigned-jobs.index') }}">
                        <i class="fas fa-clipboard-check"></i>
                        <span class="ps-1"> Assigned Jobs</span>
                    </a>
                </li>
                @endcanroute
                @canroute('field-issues.index')
                <li>
                    <a class='tp-link' href="{{ route('field-issues.index') }}">
                        <i class="fas fa-tools"></i>
                        <span class="ps-1"> Field Issues</span>
                    </a>
                </li>
                @endcanroute

                @canroute('spare-parts-requests.index')
                <li class="menu-title mt-2">Inventory & spare parts team</li>
                @endcanroute

                @canroute('spare-parts-requests.index')
                <li>
                    <a class='tp-link' href="{{ route('spare-parts-requests.index') }}">
                        <i class="fas fa-cogs"></i>

                        <span class="ps-1">Spare Parts Request </span>
                    </a>
                </li>
                @endcanroute

                {{-- 
                <li>
                    <a class='tp-link' href="{{ route('in-hand-products.index') }}">
                        <i class="fas fa-user-check"></i>
                        <span>Assign Products </span>
                    </a>
                </li> --}}
                @canroute('support-ticket.index')
                <li class="menu-title mt-2">Customer Care Executives</li>
                @endcanroute

                @canroute('app-desk.chats.index')
                <li>
                    <a class='tp-link' href="{{ route('app-desk.chats.index') }}">
                        <i class="fas fa-comments"></i>
                        <span class="ps-1"> App Chats </span>
                    </a>
                </li>
                @endcanroute
                @canroute('app-desk.enquiries.index')
                <li>
                    <a class='tp-link' href="{{ route('app-desk.enquiries.index') }}">
                        <i class="fas fa-envelope-open-text"></i>
                        <span class="ps-1"> App Enquiries </span>
                    </a>
                </li>
                @endcanroute
                @canroute('app-desk.changes.index')
                <li>
                    <a class='tp-link' href="{{ route('app-desk.changes.index') }}">
                        <i class="fas fa-file-contract"></i>
                        <span class="ps-1"> AMC Change Requests </span>
                    </a>
                </li>
                @endcanroute
                @canroute('app-desk.offers.index')
                <li>
                    <a class='tp-link' href="{{ route('app-desk.offers.index') }}">
                        <i class="fas fa-bullhorn"></i>
                        <span class="ps-1"> App Offers </span>
                    </a>
                </li>
                @endcanroute
                @canroute('support-ticket.index')
                <li>
                    <a class='tp-link' href="{{ route('support-ticket.index') }}">
                        <i class="fas fa-life-ring"></i>
                        <span class="ps-1"> Tickets </span>
                    </a>
                </li>
                @endcanroute
                

                {{-- 
                <li class="menu-title mt-2">App UI Settings</li>

                <li>
                    <a href="#sduiMenu" data-bs-toggle="collapse">
                        <i class="fas fa-mobile-alt"></i>
                        <span class="ps-1"> SDUI Management </span>
                        <span class="menu-arrow"></span>
                    </a>
                    <div class="collapse" id="sduiMenu">
                        <ul class="nav-second-level">
                            <li>
                                <a class='tp-link' href="{{ route('admin.sdui.pages.index') }}">Pages</a>
                            </li>
                            <li>
                                <a class='tp-link' href="{{ route('admin.sdui.settings.index') }}">Settings</a>
                            </li>
                        </ul>
                    </div>
                </li> 
                --}}


            </ul>
        </div>
        <!-- End Sidebar -->

        <div class="clearfix"></div>

    </div>
</div>
