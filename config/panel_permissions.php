<?php

/*
|--------------------------------------------------------------------------
| Web panel permissions (CRM, Warehouse, E-commerce)
|--------------------------------------------------------------------------
|
| 'modules'  : every permission in the system. Name = "{Module} {Action}".
|              Seeded by Database\Seeders\PermissionSeeder.
| 'prefixes' : route-name prefix => module. The action is worked out from the
|              rest of the route name (index => List, store => Create, ...).
|              See App\Support\PanelPermission.
| 'routes'   : exact route name => permission (overrides the prefix rule).
|              null means "logged-in staff only, no permission needed".
|
| Routes that match nothing here only need a logged-in staff member.
| The "Super Admin" role bypasses every check.
|
*/

$crud = ['List', 'Create', 'Edit', 'Delete'];
$crudView = [...$crud, 'View'];

return [

    'super_admin_role' => 'Super Admin',

    'modules' => [
        // ================= CRM =================
        'CRM Dashboard' => ['View'],

        // Access Control
        'Staff' => $crudView,
        'Roles' => $crud,
        'Permission' => $crud,
        'Attendance' => ['List', 'Mark', 'Delete'],
        'Attendance Report' => ['List'],

        // Accounts
        'Transactions' => ['List', 'Export'],
        'Payments' => ['List', 'Create'],
        'Withdraw' => ['List', 'Create', 'Approve'],
        'Cash Received' => ['List', 'View', 'Edit'],
        'Reimbursement' => [...$crudView, 'Approve'],
        'Sales' => [...$crudView, 'Download'],
        'Client' => ['List', 'Create', 'Edit', 'View'],
        'Invoice' => ['List'],
        'Pay To Vendors' => $crudView,
        'Creditors Report' => ['List'],
        'Expenses' => [...$crudView, 'Approve'],
        'Stock Report' => ['List', 'Create', 'Edit'],
        'Low Stock Alert' => ['List'],
        'KYC Log' => ['List', 'View', 'Approve'],

        // Customer Management
        'Customer' => $crudView,
        'Complaints' => $crudView,
        'Feedback' => ['List', 'Create', 'Delete', 'Review'],
        'Engineers' => $crudView,
        'Delivery Man' => $crudView,
        'Sales Person' => $crudView,

        // Sales
        'Sales Report' => ['List'],
        'Operations Reports' => ['List', 'Export'],
        'Sales Commissions' => ['List', 'Edit', 'Pay'],
        'Financial Reports' => ['List', 'Create', 'Delete'],
        'Leads' => [...$crudView, 'Assign'],
        'Follow Up' => $crudView,
        'Meets' => $crudView,
        'Quotations' => [...$crudView, 'Assign', 'Download'],
        'Audits' => [...$crudView, 'Download', 'Import'],

        // Operation Managers
        'AMC Plans' => $crud,
        'Covered Items' => $crud,
        'Device Specific Diagnosis' => $crud,

        // Services
        'AMCs' => [...$crudView, 'Assign'],
        'Service Requests' => [...$crudView, 'Assign', 'Approve'],
        'Quick Services' => $crud,
        'Track Request' => ['List'],
        'Case Transfer' => ['List', 'Create', 'View', 'Approve'],
        'Case Closure' => ['List', 'Create', 'Approve'],
        'Chat Logs' => ['List', 'View'],
        'Activity Logs' => ['List'],
        'Pincodes' => $crud,
        'Pickup Requests' => ['List', 'View'],

        // Remote Support
        'Jobs' => [...$crudView, 'Assign'],
        'Assigned Jobs' => ['List', 'Edit', 'Delete', 'View'],
        'Field Issues' => $crudView,

        // Inventory & Spare Parts / Customer Care
        'Spare Parts Request' => ['List', 'View', 'Approve'],
        'Assign Products' => ['List', 'View'],
        'Tickets' => ['List', 'View'],

        // ================= WAREHOUSE =================
        'Warehouse Dashboard' => ['View'],
        'Warehouse Warehouses' => [...$crudView, 'Update Status'],
        'Warehouse Rack' => $crud,
        'Warehouse Vendor' => $crudView,
        'Warehouse Vendor Invoices' => $crudView,
        'Warehouse Products' => [...$crudView, 'Download'],
        'Warehouse Product Serials' => ['List', 'Create', 'Edit'],
        'Warehouse Opening Stock' => ['List', 'Import'],
        'Warehouse Scrap Items' => ['List', 'Create', 'Restore'],
        'Warehouse Warranty Master' => ['List', 'Create', 'Edit', 'View'],
        'Warehouse Track Product' => ['List'],
        'Warehouse Spare Parts Request' => ['List', 'View', 'Assign'],
        'Warehouse Stock Reports' => ['List'],
        'Warehouse Low Stock Reports' => ['List', 'Export'],

        // ================= E-COMMERCE =================
        'Ecommerce Dashboard' => ['View'],
        'Ecommerce Customers' => $crudView,
        'Ecommerce Orders' => [...$crudView, 'Update Status', 'Assign Delivery', 'Download'],
        'Ecommerce Returns' => ['Approve'],
        'Ecommerce Replacement Requests' => ['List', 'Assign', 'Update Status'],
        'Ecommerce Reviews' => ['List', 'Edit', 'Delete'],
        'Ecommerce Products' => $crudView,
        'Ecommerce Categories' => $crudView,
        'Ecommerce Brands' => $crud,
        'Ecommerce Product Variants' => $crudView,
        'Ecommerce Collections' => $crud,
        'Ecommerce Scrap Items' => ['List'],
        'Ecommerce Coupons' => $crud,
        'Ecommerce Subscribers' => ['List', 'Delete', 'Send Mail'],
        'Ecommerce Contacts' => ['List', 'View', 'Delete'],
        'Ecommerce Banner' => $crudView,
        'Ecommerce Product Deal Offer' => $crudView,
    ],

    // Panel each module belongs to (for grouping on the Roles screen).
    'panels' => [
        'Warehouse' => 'Warehouse ',
        'E-commerce' => 'Ecommerce ',
    ],

    'prefixes' => [
        // CRM
        'crm.dashboard' => 'CRM Dashboard',
        'staff' => 'Staff',
        'roles' => 'Roles',
        'role' => 'Roles',
        'permission' => 'Permission',
        'attendance' => 'Attendance',
        'transactions' => 'Transactions',
        'withdraw' => 'Withdraw',
        'cash-received' => 'Cash Received',
        'reimbursement' => 'Reimbursement',
        'sales' => 'Sales',
        'client' => 'Client',
        'invoice' => 'Invoice',
        'pay-to-vendors' => 'Pay To Vendors',
        'creditors-report' => 'Creditors Report',
        'expenses' => 'Expenses',
        'stock-report' => 'Stock Report',
        'kyc-log' => 'KYC Log',
        'customer' => 'Customer',
        'complaints' => 'Complaints',
        'customer-feedback' => 'Feedback',
        'engineers' => 'Engineers',
        'engineer' => 'Engineers',
        'delivery-man' => 'Delivery Man',
        'delivery' => 'Delivery Man',
        'sales-person' => 'Sales Person',
        'sales-reports' => 'Sales Report',
        'leads' => 'Leads',
        'follow-up' => 'Follow Up',
        'meets' => 'Meets',
        'quotation' => 'Quotations',
        'audit' => 'Audits',
        'amc-plans' => 'AMC Plans',
        'amc-plan' => 'AMC Plans',
        'covered-items' => 'Covered Items',
        'device-specific-diagnosis' => 'Device Specific Diagnosis',
        'amcs-lists' => 'AMCs',
        'amcs-request' => 'AMCs',
        'amc-services' => 'AMCs',
        'amc-service-requests' => 'AMCs',
        'service-request' => 'Service Requests',
        'quick-service-requests' => 'Service Requests',
        'installation-service-requests' => 'Service Requests',
        'repairing-service-requests' => 'Service Requests',
        'quick-services' => 'Quick Services',
        'track-request' => 'Track Request',
        'case-transfer' => 'Case Transfer',
        'case-closure' => 'Case Closure',
        'call-logs' => 'Chat Logs',
        'activity-logs' => 'Activity Logs',
        'pincodes' => 'Pincodes',
        'pickup-requests' => 'Pickup Requests',
        'jobs' => 'Jobs',
        'assigned-jobs' => 'Assigned Jobs',
        'field-issues' => 'Field Issues',
        'spare-parts-requests' => 'Spare Parts Request',
        'in-hand-products' => 'Assign Products',
        'assign-products' => 'Assign Products',
        'support-ticket' => 'Tickets',

        // Warehouse
        'warehouse.dashboard' => 'Warehouse Dashboard',
        'warehouse' => 'Warehouse Warehouses',
        'warehouses-list' => 'Warehouse Warehouses',
        'warehouse-list' => 'Warehouse Warehouses',
        'rack' => 'Warehouse Rack',
        'vendor_list' => 'Warehouse Vendor',
        'vendor' => 'Warehouse Vendor Invoices',
        'products' => 'Warehouse Products',
        'product-list' => 'Warehouse Products',
        'opening-stock' => 'Warehouse Opening Stock',
        'scrap-items' => 'Warehouse Scrap Items',
        'warranty-master' => 'Warehouse Warranty Master',
        'track-product' => 'Warehouse Track Product',
        'spare-parts' => 'Warehouse Spare Parts Request',
        'stock-reports' => 'Warehouse Stock Reports',
        'warehouse.stock-report' => 'Warehouse Stock Reports',
        'warehouse.low-stock' => 'Warehouse Low Stock Reports',
        'low-stock' => 'Warehouse Low Stock Reports',

        // E-commerce
        'e-commerce.dashboard' => 'Ecommerce Dashboard',
        'ec.customer' => 'Ecommerce Customers',
        'order' => 'Ecommerce Orders',
        'order.return' => 'Ecommerce Returns',
        'order.replacement-requests' => 'Ecommerce Replacement Requests',
        'order-feedback' => 'Ecommerce Reviews',
        'ec.product' => 'Ecommerce Products',
        'category' => 'Ecommerce Categories',
        'categorie' => 'Ecommerce Categories',
        'child' => 'Ecommerce Categories',
        'parent' => 'Ecommerce Categories',
        'sub' => 'Ecommerce Categories',
        'brand' => 'Ecommerce Brands',
        'variant' => 'Ecommerce Product Variants',
        'collection' => 'Ecommerce Collections',
        'coupon' => 'Ecommerce Coupons',
        'subscriber' => 'Ecommerce Subscribers',
        'contact' => 'Ecommerce Contacts',
        'website.banner' => 'Ecommerce Banner',
        'product-deals' => 'Ecommerce Product Deal Offer',
    ],

    'routes' => [
        // Dashboards (landing pages)
        'crm/index' => 'CRM Dashboard View',
        'warehouse/index' => 'Warehouse Dashboard View',
        'e-commerce/index' => 'Ecommerce Dashboard View',

        // Routes named without a dot
        'transactions' => 'Transactions List',
        'payments' => 'Payments List',
        'withdraw' => 'Withdraw List',
        'reimbursement' => 'Reimbursement List',
        'kyc-log' => 'KYC Log List',
        'low-stock-alert' => 'Low Stock Alert List',
        'scrap-items' => 'Ecommerce Scrap Items List',
        'send-mails' => 'Ecommerce Subscribers Send Mail',

        // Special cases
        'assign.role' => 'Staff Edit',
        'payments.create' => 'Payments Create',
        'payments.store' => 'Payments Create',
        'revenue' => 'Payments List',
        'lead-conversion-report.index' => 'Sales Report List',
        'operations-reports.index' => 'Operations Reports List',
        'sales-commissions.index' => 'Sales Commissions List',
        'sales-commissions.rate' => 'Sales Commissions Edit',
        'sales-commissions.payout' => 'Sales Commissions Pay',
        'financial-reports.index' => 'Financial Reports List',
        'financial-reports.expense-store' => 'Financial Reports Create',
        'financial-reports.expense-delete' => 'Financial Reports Delete',
        'complaints.escalate' => 'Complaints Edit',

        'attendance.report' => 'Attendance Report List',
        'attendance.store' => 'Attendance Mark',
        'attendance.bulk' => 'Attendance Mark',
        'spare-parts.admin-approval' => 'Spare Parts Request Approve',
        'spare-parts.picked' => 'Spare Parts Request Approve',
        'spare-parts.warehouse-approval' => 'Spare Parts Request Approve',
        'spare-parts.quote' => 'Spare Parts Request Approve',
        'spare-parts.customer-decision' => 'Spare Parts Request Approve',
        'spare-parts.payment' => 'Spare Parts Request Approve',
        'spare-parts.issue' => 'Spare Parts Request Approve',
        'vendor.receive-stock' => 'Warehouse Vendor Invoices Edit',
        'amcs-request.add-device' => 'AMCs Edit',
        'delivery.order' => 'Ecommerce Orders List',
        'delivery.order-status' => 'Ecommerce Orders Update Status',
        'delivery.cod-collect' => 'Cash Received Edit',
        'delivery.cod-settle' => 'Cash Received Edit',
        'amcs-request.upgrade' => 'AMCs Edit',
        'amcs-request.renew' => 'AMCs Create',
        'product-list.get-serial-data' => 'Warehouse Product Serials List',
        'product-list.save-serial' => 'Warehouse Product Serials Create',
        'product-list.update-serial' => 'Warehouse Product Serials Edit',

        // Shared look-ups used by many screens: login only
        'customers.search.by-first-name' => null,
        'get-diagnosis-list' => null,
        'fetch-client.view' => null,
        'e-commerce.sidebar-unread-counts' => null,
        'amcs-lists.unread-count' => null,
        'staff.approve.task' => 'Staff Edit',
    ],
];
