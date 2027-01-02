<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Admin\SduiPageController;
use App\Http\Controllers\Admin\SduiSettingController;
use App\Http\Controllers\AmcController;
use App\Http\Controllers\AmcServicesController;
use App\Http\Controllers\AssignedJobController;
use App\Http\Controllers\Auth\SocialController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CallLogController;
use App\Http\Controllers\CaseTransferController;
use App\Http\Controllers\CashReceivedController;
use App\Http\Controllers\ClientReceiptController;
use App\Http\Controllers\CreditorsReportController;
use App\Http\Controllers\CrmDashboardController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\Delivery;
use App\Http\Controllers\EngineerController;
use App\Http\Controllers\ExpensesController;
use App\Http\Controllers\FieldIssuesController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\InHandProductController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\KycLogController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LowStockController;
use App\Http\Controllers\MeetController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PayToVendorController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PickupRequestController;
use App\Http\Controllers\PincodeController;
use App\Http\Controllers\QuickServiceController;
use App\Http\Controllers\QuickServiceRequestController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReimbursementController;
use App\Http\Controllers\RemoteSupportJobController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SaleReportController;
use App\Http\Controllers\SalesInvoicingController;
use App\Http\Controllers\SalesPersonController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\SparePartController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StockReportController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\TrackRequestController;
use App\Http\Controllers\TransactionsController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\AuditWebController;
use App\Http\Controllers\WithdrawController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('comming-soon');
})->name('comming-soon');

Route::get('/auth/{provider}/redirect', [SocialController::class, 'redirectToProvider'])
    ->whereIn('provider', ['google', 'facebook', 'github'])
    ->name('auth.redirect');

Route::get('/auth/{provider}/callback', [SocialController::class, 'handleProviderCallback'])
    ->whereIn('provider', ['google', 'facebook', 'github'])
    ->name('auth.callback');

// Password Reset Routes
Route::prefix('password')->name('password.')->group(function () {
    // Show forgot password form
    Route::get('/forgot', [PasswordResetController::class, 'showForgotPasswordForm'])
        ->name('forgot');
    
    // Send password reset link
    Route::post('/send-reset-link', [PasswordResetController::class, 'sendResetLink'])
        ->name('send-reset-link');
    
    // Show reset password form
    Route::get('/reset', [PasswordResetController::class, 'showResetForm'])
        ->name('reset');
    
    // Reset password
    Route::post('/reset', [PasswordResetController::class, 'resetPassword'])
        ->name('update');
    
    // API Routes for AJAX (from frontend modal)
    Route::post('/api/send-reset-link', [PasswordResetController::class, 'apiSendResetLink'])
        ->name('api.send-reset-link');
    
    // API Reset password
    Route::post('/api/reset', [PasswordResetController::class, 'apiResetPassword'])
        ->name('api.reset');
});

// Public admin-panel legal pages
Route::view('/admin/privacy-policy', 'admin.privacy-policy')->name('admin.privacy-policy');
Route::view('/admin/terms-and-conditions', 'admin.terms-and-conditions')->name('admin.terms-and-conditions');
Route::view('/admin/delete-account', 'admin.delete-account')->name('admin.delete-account');
Route::controller(AuthController::class)->group(function () {
    Route::get('/admin/login', 'login')->name('login');
    Route::post('/admin/login', 'loginStore')->name('loginStore');
    Route::post('/admin/send-otp', 'sendOtp')->name('send-otp');
    Route::get('/admin/signup', 'signup')->name('signup');
    Route::post('/admin/signup', 'register')->name('register');
    Route::get('/admin/recover-password', 'recover_password')->name('recover-password');
    Route::middleware('auth:staff_web')->group(function () {
        Route::get('/crm/profile', 'profile')->name('profile');
        Route::post('/crm/profile/update', 'updateProfile')->name('staff.profile.update');
        Route::post('/crm/profile/documents', 'updateProfileDocuments')->name('staff.profile.documents.update');
        Route::post('/crm/profile/password-update', 'updatePassword')->name('staff.password.update');
        Route::post('/admin/logout', 'logout')->name('logout');
    });
});

// Public Demo Error Pages
Route::get('/demo/404', function () {
    return view('404');
})->name('404');

Route::get('/demo/500', function () {
    return view('500');
})->name('500');

Route::get('/demo/503', function () {
    return view('503');
})->name('503');

// Backward-compatible shortcuts for the warehouse branch reports.
// The canonical routes live under /demo/warehouse and keep the warehouse
// authentication/permission middleware applied by routes/warehouse.php.
Route::redirect('/demo/branch-report', '/demo/warehouse/branch-report');
Route::redirect('/demo/branch-stock', '/demo/warehouse/branch-stock');

// Firebase Messaging Service Worker
Route::get('/demo/firebase-messaging-sw.js', function () {
    $config = config('services.firebase_web');
    abort_unless(collect($config)->only(['api_key', 'auth_domain', 'project_id', 'messaging_sender_id', 'app_id'])->every(fn ($value) => filled($value)), 404);

    return response()
        ->view('crm.firebase-messaging-sw', ['firebaseConfig' => [
            'apiKey' => $config['api_key'],
            'authDomain' => $config['auth_domain'],
            'projectId' => $config['project_id'],
            'messagingSenderId' => $config['messaging_sender_id'],
            'appId' => $config['app_id'],
        ]])
        ->header('Content-Type', 'application/javascript')
        ->header('Service-Worker-Allowed', '/demo/');
});

Route::prefix('/demo')->middleware(['auth:staff_web', 'panel.permission', 'crm.notifications'])->group(function () {

    // Customer App desk: enquiries, AMC change requests, support chats and offers
    Route::prefix('/crm/app-desk')->name('app-desk.')->controller(\App\Http\Controllers\CustomerAppDeskController::class)->group(function () {
        Route::get('/enquiries', 'enquiries')->name('enquiries.index');
        Route::post('/enquiries/{enquiry}', 'updateEnquiry')->name('enquiries.update');
        Route::get('/amc-requests', 'changes')->name('changes.index');
        Route::post('/amc-requests/{change}', 'updateChange')->name('changes.update');
        Route::get('/chats', 'chats')->name('chats.index');
        Route::get('/chats/{chat}', 'showChat')->name('chats.show');
        Route::post('/chats/{chat}', 'replyChat')->name('chats.reply');
        Route::get('/offers', 'offers')->name('offers.index');
        Route::post('/offers', 'sendOffer')->name('offers.send');
    });

    Route::prefix('/crm/notifications')->controller(\App\Http\Controllers\CrmNotificationController::class)->group(function () {
        Route::get('/', 'index')->name('crm.notifications.index');
        Route::post('/device-token', 'storeDeviceToken')->name('crm.notifications.device-token');
        Route::post('/read-all', 'readAll')->name('crm.notifications.read-all');
        Route::delete('/', 'destroyAll')->name('crm.notifications.destroy-all');
        Route::post('/{notification}/read', 'read')->name('crm.notifications.read');
    });

    // 503
    // Route::get('/crm/profile', function () {
    //     return view('/crm/profile');
    // })->name('profile');

    // Index
    // Create
    // Store
    // Delete
    // Edit
    // Update
    // View

    // *******************************************************************************************************************************************************
    // *******************************************************************************************************************************************************
    // ********************************************************************      CRM       *******************************************************************
    // *******************************************************************************************************************************************************
    // *******************************************************************************************************************************************************

    // Index Page
    Route::get('/crm/index', [CrmDashboardController::class, 'index'])->name('crm/index');
    Route::get('/crm/dashboard-data', [CrmDashboardController::class, 'data'])->name('crm.dashboard.data');
    Route::get('/crm/dashboard-report', [CrmDashboardController::class, 'report'])->name('crm.dashboard.report');

    // ------------------------------------------------------------ Access Control ( Staff Page) -------------------------------------------------------------

    Route::prefix('/crm')->group(function () {

        Route::controller(StaffController::class)->group(function () {
            Route::get('/staff', 'index')->name('staff.index');
            Route::get('/create-staff/{role?}', 'create')->name('staff.create');
            Route::post('/store-staff', 'store')->name('staff.store');
            Route::delete('/delete-staff/{id}', 'delete')->name('staff.delete');

            Route::get('/edit-staff/{id}', 'edit')->name('staff.edit');
            Route::get('/view-staff/{id}', 'view')->name('staff.view');
            Route::put('/update-staff/{id}', 'update')->name('staff.update');

            Route::put('/assign-role-to-staff/{id}', 'assignRole')->name('assign.role');
            Route::post('/approve-task', 'approveTask')->name('staff.approve.task');
        });

        // ------------------------------------------------------------ Access Control ( Staff Attendance ) -------------------------------------------------------------
        Route::controller(\App\Http\Controllers\StaffAttendanceController::class)->group(function () {
            Route::get('/attendance', 'index')->name('attendance.index');
            Route::post('/attendance', 'store')->name('attendance.store');
            Route::post('/attendance/bulk', 'bulk')->name('attendance.bulk');
            Route::delete('/attendance/{attendance}', 'destroy')->name('attendance.destroy');
            Route::get('/attendance-report', 'report')->name('attendance.report');
        // Self-service attendance for the currently signed-in web-panel staff member.
        Route::get('/my-attendance', 'mine')->name('attendance.mine');
        Route::post('/my-attendance/check-in', 'checkIn')->name('attendance.check-in');
        Route::post('/my-attendance/check-out', 'checkOut')->name('attendance.check-out');
        });

        // ------------------------------------------------------------ Customer Management ( Complaints & Feedback ) -------------------------------------------------------------
        Route::controller(\App\Http\Controllers\CustomerComplaintController::class)->group(function () {
            Route::get('/complaints', 'index')->name('complaints.index');
            Route::get('/complaints/create', 'create')->name('complaints.create');
            Route::post('/complaints', 'store')->name('complaints.store');
            Route::get('/complaints/customer-services/{customer}', 'customerServices')->name('complaints.customer-services');
            Route::get('/complaints/{complaint}', 'show')->name('complaints.show');
            Route::get('/complaints/{complaint}/edit', 'edit')->name('complaints.edit');
            Route::put('/complaints/{complaint}', 'update')->name('complaints.update');
            Route::post('/complaints/{complaint}/progress', 'progress')->name('complaints.progress');
            Route::post('/complaints/{complaint}/escalate', 'escalate')->name('complaints.escalate');
            Route::delete('/complaints/{complaint}', 'destroy')->name('complaints.destroy');
        });

        // ------------------------------------------------------------ Service Requests ( Cancel / Close with authorisation ) -------------------------------------------------------------
        Route::controller(\App\Http\Controllers\CaseClosureController::class)->group(function () {
            Route::get('/case-closure', 'index')->name('case-closure.index');
            Route::post('/case-closure', 'store')->name('case-closure.store');
            Route::post('/case-closure/{closure}/approve', 'approve')->name('case-closure.approve');
            Route::post('/case-closure/{closure}/reject', 'reject')->name('case-closure.reject');
            Route::post('/case-closure/{closure}/withdraw', 'withdraw')->name('case-closure.withdraw');
            Route::post('/case-closure/{closure}/reopen', 'reopen')->name('case-closure.reopen');
        });

        Route::post('/customers/{customer}/interactions', [\App\Http\Controllers\CustomerInteractionController::class, 'store'])->whereNumber('customer')->name('customer.interactions.store');
        Route::delete('/customer-interactions/{interaction}', [\App\Http\Controllers\CustomerInteractionController::class, 'destroy'])->whereNumber('interaction')->name('customer.interactions.destroy');

        Route::controller(\App\Http\Controllers\CustomerFeedbackController::class)->group(function () {
            Route::get('/customer-feedback', 'index')->name('customer-feedback.index');
            Route::post('/customer-feedback', 'store')->name('customer-feedback.store');
            Route::post('/customer-feedback/{feedback}/review', 'review')->name('customer-feedback.review');
            Route::delete('/customer-feedback/{feedback}', 'destroy')->name('customer-feedback.destroy');
        });

        // ------------------------------------------------------------ Access Control ( Roles Page) -------------------------------------------------------------
        // completed
        Route::controller(RoleController::class)->group(function () {
            Route::get('/roles', 'index')->name('roles.index');
            Route::get('/create-role', 'create')->name('roles.create');
            Route::post('/store-role', 'store')->name('role.store');
            Route::get('/edit-role/{id}', 'edit')->name('roles.edit');
            Route::put('/update-role/{id}', 'update')->name('role.update');
            Route::delete('/delete-role/{id}', 'delete')->name('role.delete');
        });

        // ------------------------------------------------------------ Access Control ( Permission Page) -------------------------------------------------------------
        // completed
        Route::controller(PermissionController::class)->group(function () {
            Route::get('/permission', 'index')->name('permission.index');
            Route::get('/create-permission', 'create')->name('permission.create');
            Route::post('/store-permission', 'store')->name('permission.store');
            Route::get('/edit-permission/{id}', 'edit')->name('permission.edit');
            Route::put('/update-permission/{id}', 'update')->name('permission.update');
            Route::delete('/delete-permission/{id}', 'delete')->name('permission.delete');
        });
    });

    // ------------------------------------------------------------ Accounts module (7 menu items) -------------------------------------------------------------
    Route::prefix('/crm/accounts')->name('accounts.')->group(function () {
        $id = '[0-9]{1,18}';
        $sale = 'order|service|part|amc|invoice|manual';

        Route::controller(\App\Http\Controllers\Accounts\DashboardController::class)->group(function () {
            Route::get('/dashboard', 'index')->name('dashboard');
            Route::get('/branch-setup', 'settings')->name('settings');
            Route::post('/branch-setup', 'saveSettings')->name('settings.save');
            Route::post('/record-branch', 'recordBranch')->name('record-branch');
        });
        Route::controller(\App\Http\Controllers\Accounts\InvoiceController::class)->prefix('/invoices')->name('invoices.')->group(function () use ($id, $sale) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/units', 'units')->name('units');
            Route::get('/draft/{id}', 'edit')->where('id', $id)->name('edit');
            Route::put('/draft/{id}', 'update')->where('id', $id)->name('update');
            Route::get('/{type}/{id}', 'show')->where(['type' => $sale, 'id' => $id])->name('show');
            Route::post('/{type}/{id}/pay', 'pay')->where(['type' => $sale, 'id' => $id])->name('pay');
            Route::post('/{type}/{id}/cancel', 'cancel')->where(['type' => $sale, 'id' => $id])->name('cancel');
            Route::post('/{type}/{id}/refund', 'refund')->where(['type' => $sale, 'id' => $id])->name('refund');
            Route::post('/refunds/{refund}/decide', 'decideRefund')->where('refund', $id)->name('refund-decide');
            Route::post('/refunds/{refund}/pay', 'payRefund')->where('refund', $id)->name('refund-pay');
            Route::get('/{type}/{id}/download', 'download')->where(['type' => $sale, 'id' => $id])->name('download');
        });
        Route::controller(\App\Http\Controllers\Accounts\PurchaseController::class)->prefix('/purchases')->name('purchases.')->group(function () use ($id) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->where('id', $id)->name('show');
            Route::get('/{id}/edit', 'edit')->where('id', $id)->name('edit');
            Route::put('/{id}', 'update')->where('id', $id)->name('update');
            Route::post('/{id}/decide', 'decide')->where('id', $id)->name('decide');
            Route::post('/{id}/pay', 'pay')->where('id', $id)->name('pay');
            Route::post('/{id}/return', 'returnGoods')->where('id', $id)->name('return');
            Route::post('/returns/{return}/decide', 'decideReturn')->where('return', $id)->name('return-decide');
        });
        Route::controller(\App\Http\Controllers\Accounts\ReceiptController::class)->prefix('/receipts')->name('receipts.')->group(function () use ($id) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/app/{id}/decide', 'decideApp')->where('id', $id)->name('app-decide');
            Route::post('/cash/{id}/handover', 'handover')->where('id', $id)->name('handover');
            Route::get('/{origin}/{id}', 'show')->where(['origin' => '[a-z_]+', 'id' => '[0-9-]{1,40}'])->name('show');
            Route::get('/{origin}/{id}/download', 'download')->where(['origin' => '[a-z_]+', 'id' => '[0-9-]{1,40}'])->name('download');
        });
        Route::controller(\App\Http\Controllers\Accounts\ExpenseController::class)->prefix('/expenses')->name('expenses.')->group(function () use ($id) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/expense/{id}/submit', 'submit')->where('id', $id)->name('submit');
            Route::get('/{type}/{id}', 'show')->where(['type' => 'expense|reimbursement|payout|commission', 'id' => $id])->name('show');
            Route::post('/{type}/{id}/decide', 'decide')->where(['type' => 'expense|reimbursement|payout', 'id' => $id])->name('decide');
            Route::post('/{type}/{id}/pay', 'pay')->where(['type' => 'expense|reimbursement|payout', 'id' => $id])->name('pay');
        });
        Route::get('/outstanding', [\App\Http\Controllers\Accounts\OutstandingController::class, 'index'])->name('outstanding.index');
        Route::get('/outstanding/{type}/{id}/statement', [\App\Http\Controllers\Accounts\OutstandingController::class, 'statement'])->where(['type' => 'customer|vendor', 'id' => $id])->name('outstanding.statement');
        Route::get('/reports', [\App\Http\Controllers\Accounts\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [\App\Http\Controllers\Accounts\ReportController::class, 'export'])->name('reports.export');
    });

    // ------------------------------------------------------------ Accounts Page -------------------------------------------------------------

    // Transactions Page
    Route::get('/crm/transactions', [TransactionsController::class, 'index'])->name('transactions');
    Route::get('/crm/transactions/export', [TransactionsController::class, 'export'])->name('transactions.export');

    // Payment Page
    Route::get('/crm/payments', [PaymentController::class, 'index'])->name('payments');
    // Manual customer payment entry and revenue tracking
    Route::get('/crm/payments/create', [\App\Http\Controllers\CustomerPaymentController::class, 'create'])->name('payments.create');
    Route::post('/crm/payments', [\App\Http\Controllers\CustomerPaymentController::class, 'store'])->name('payments.store');
    Route::get('/crm/revenue', [\App\Http\Controllers\RevenueController::class, 'index'])->name('revenue');

    // Cash Received from Customer (Accounts Section)
    Route::controller(CashReceivedController::class)->group(function () {
        // Cash Received List Page
        Route::get('/crm/accounts-cash', 'index')->name('cash-received.index');
        // View Cash Received Details
        Route::get('/crm/accounts-cash/{id}', 'view')->whereNumber('id')->name('cash-received.view');
        // Mark as Received by Account Team
        Route::post('/crm/accounts-cash/{id}/mark-received', 'markAsReceived')->name('cash-received.mark-received');
        // AJAX: Get Staff List
        Route::get('/crm/accounts-cash/staff-list', 'getStaffList')->name('cash-received.staff-list');
        // AJAX: Get Customer List
        Route::get('/crm/accounts-cash/customer-list', 'getCustomerList')->name('cash-received.customer-list');
    });

    // Reimbursement Page
    Route::controller(ReimbursementController::class)->group(function () {
        Route::get('/crm/reimbursement', 'index')->name('reimbursement');
        // Expenses Create Page
        Route::get('/crm/reimbursement-expenses', 'create')->name('reimbursement.create');
        // Store Expense
        Route::post('/crm/store-reimbursements', 'store')->name('reimbursement.store');
        // View Expense
        Route::get('/crm/view-reimbursement/{id}', 'view')->name('reimbursement.view');
        // Edit Expense
        Route::get('/crm/edit-reimbursement/{id}', 'edit')->name('reimbursement.edit');
        // Update Expense
        Route::put('/crm/update-reimbursement/{id}', 'update')->name('reimbursement.update');
        // Delete Expense
        Route::delete('/crm/delete-reimbursement/{id}', 'delete')->name('reimbursement.delete');
        // Update Expense Status
        Route::post('/crm/update-reimbursement-status/{id}', 'updateStatus')->name('reimbursement.update-status');
    });

    // Withdraw Page
    Route::get('/crm/withdraw', [WithdrawController::class, 'index'])->name('withdraw');
    Route::post('/crm/withdraw', [WithdrawController::class, 'store'])->name('withdraw.store');
    Route::patch('/crm/withdraw/{withdrawal}/status', [WithdrawController::class, 'updateStatus'])->name('withdraw.status');

    // KYC Log Page
    Route::get('/crm/kyc-log', [KycLogController::class, 'index'])->name('kyc-log');
    Route::get('/crm/kyc-log/{id}', [KycLogController::class, 'view'])->name('kyc-log.view');
    Route::put('/crm/kyc-log/{id}/status', [KycLogController::class, 'updateStatus'])->name('kyc-log.update-status');

    // ######################## Sales Invoicing  ########################

    Route::controller(SalesInvoicingController::class)->group(function () {
        //  Sales Invoicing List Page
        Route::get('/crm/sales-invoicing', 'index')->name('sales.index');
        // Create Sales Invoicing List Page
        Route::get('/crm/create-sales-invoicing', 'create')->name('sales.create');
        Route::post('/crm/sales-invoicing', 'store')->name('sales.store');
        Route::post('/crm/sales-invoicing/{id}/status', 'updateStatus')->name('sales.status');
        Route::delete('/crm/sales-invoicing/{id}', 'destroy')->name('sales.destroy');
        Route::get('/crm/sales-invoicing/{id}/edit', 'edit')->name('sales.edit');
        Route::put('/crm/sales-invoicing/{id}', 'update')->name('sales.update');
        Route::get('/crm/sales-invoicing/{id}', 'show')->name('sales.show');
        Route::get('/crm/sales-invoicing/{id}/pdf', 'downloadPdf')->name('sales.pdf');
        Route::post('/crm/sales-invoicing/{id}/send-pdf', 'sendPdf')->name('sales.send-pdf');
        Route::get('/crm/sales-invoicing/{id}/return', 'createReturn')->name('sales.return.create');
        Route::post('/crm/sales-invoicing/{id}/return', 'storeReturn')->name('sales.return.store');
        // View Sales Invoicing List Page
        Route::get('/crm/view-sales-invoicing', 'view')->name('sales.view');
    });

    // ######################## Client Receipts  ########################

    Route::controller(ClientReceiptController::class)->group(function () {
        // Client Receipts List Page
        Route::get('/crm/client-receipts', 'index')->name('client.index');
        // Create Client Recipot Page
        Route::get('/crm/create-client-receipts', 'create')->name('client.create');
        // View Client Receipt Page
        Route::get('/crm/view-client-receipts', 'view')->name('client.view');
        // Edit Client Receipt Page
        Route::get('/crm/edit-client-receipts', 'edit')->name('client.edit');
    });

    // ######################## Payments to Vendors  ########################

    Route::controller(PayToVendorController::class)->group(function () {
        // Payments to Vendors List Page
        Route::get('/crm/payments-to-vendor', 'index')->name('pay-to-vendors.index');
        // Create Payments to Vendors List Page
        // Route::get('/crm/create-payments-to-vendor', 'create')->name('pay-to-vendors.create');

        // Create Vendor Purchase Bill Page
        Route::get('/crm/create-payments-to-vendor', 'create')->name('pay-to-vendors.create');
        // Store Vendor Purchase Bill
        Route::post('/crm/create-payments-to-vendor', 'store')->name('pay-to-vendors.store');
        // View Vendor Purchase Bill Page
        Route::get('/crm/view-payments-to-vendor/{id}', 'view')->name('pay-to-vendors.view');
        // Edit Vendor Purchase Bill Page
        Route::get('/crm/edit-payments-to-vendor/{id}', 'edit')->name('pay-to-vendors.edit');
        // Update Vendor Purchase Bill
        Route::put('/crm/edit-payments-to-vendor{id}', 'update')->name('pay-to-vendors.update');
        // Delete Vendor Purchase Bill
        Route::delete('/crm/payments-to-vendor{id}', 'destroy')->name('pay-to-vendors.destroy');
    });

    // ######################## Creditors Report  ########################

    Route::controller(CreditorsReportController::class)->group(function () {
        // Creditors Report List Page
        Route::get('/crm/creditors-report', 'index')->name('creditors-report.index');
    });

    // ######################## Expenses  ########################

    Route::controller(ExpensesController::class)->group(function () {
        // Expenses List Page
        Route::get('/crm/expenses', 'index')->name('expenses.index');
        // Create Expenses List Page
        Route::get('/crm/create-expenses', 'create')->name('expenses.create');
        // Store Expenses List Page
        Route::post('/crm/store-expenses', 'store')->name('expenses.store');
        // View Expenses List Page
        Route::get('/crm/view-expenses/{id}', 'view')->name('expenses.view');
        // Edit Expenses List Page
        Route::get('/crm/edit-expenses/{id}', 'edit')->name('expenses.edit');
        // Update Expenses List Page
        Route::put('/crm/update-expenses/{id}', 'update')->name('expenses.update');
        // Delete Expenses List Page
        Route::delete('/crm/delete-expenses/{id}', 'delete')->name('expenses.delete');
        Route::patch('/crm/expenses/{id}/status', 'updateStatus')->name('expenses.status');
    });

    // ######################## Stock Request  ########################

    Route::controller(StockReportController::class)->group(function () {
        // Stock Request Page
        Route::get('/crm/stock-report', 'index')->name('stock-report.index');
        Route::get('/warehouse/stock-report', 'warehouseIndex')->name('warehouse.stock-report.index');
        // Stock report as Excel (same filters as the page)
        Route::get('/crm/stock-report/export', 'export')->name('stock-report.export');
    });

    // ######################## Low Stock Alert  ########################

    Route::controller(LowStockController::class)->group(function () {
        // Low Stock Alert Page
        Route::get('/crm/low-stock-alert', 'index')->name('low-stock-alert');
    });

    // ------------------------------------------------------------ Customer Page -------------------------------------------------------------

    Route::controller(CustomerController::class)->group(function () {
        // Customers Page
        Route::get('/crm/customers', 'index')->name('customer.index');
        // Create Customer Page
        Route::get('/crm/create-customer', 'create')->name('customer.create');
        // Store Customer Detail
        Route::post('/crm/store-customer', 'store')->name('customer.store');
        // View Customer Page
        Route::get('/crm/view-customer/{id}', 'view')->name('customer.view');
        // Edit Customer Page
        Route::get('/crm/edit-customer/{id}', 'edit')->name('customer.edit');
        // Update Customer Page
        Route::put('/crm/update-customer/{id}', 'update')->name('customer.update');
        // Delete Customer Page
        Route::delete('/crm/delete-customer/{id}', 'delete')->name('customer.delete');
        // Search Customer by First Name
        Route::get('/crm/search-customer-by-first-name', 'searchByFirstName')->name('customers.search.by-first-name');
    });

    // ------------------------------------------------------------ Engineers Page -------------------------------------------------------------

    Route::controller(EngineerController::class)->group(function () {
        // Engineers Page
        Route::get('/crm/engineers', 'index')->name('engineers.index');
        // Create Engineer Page
        Route::get('/crm/create-staff', 'create')->name('engineer.create');
        // Store Engineer Page
        Route::post('/crm/store-engineers', 'store')->name('engineer.store');
        // View Engineer Page
        Route::get('/crm/view-engineer/{id}', 'view')->name('engineer.view');
        // Edit Engineer Page
        Route::get('/crm/edit-engineer/{id}', 'edit')->name('engineer.edit');
        // Update Engineer Page
        Route::put('/crm/update-engineer/{id}', 'update')->name('engineer.update');
        // Delete Engineer Page
        Route::delete('/crm/delete-engineer/{id}', 'delete')->name('engineer.delete');
        // Visit Detail Page
        Route::get('/crm/engineer-visit-detail/{id}', 'visitDetail')->name('engineers.visit-detail');
    });

    // Task Engineer Page
    Route::get('/crm/engineer-tasks', function () {
        return view('/crm/engineers/task');
    })->name('engineers.task');

    // ------------------------------------------------------------ Delivery Man Page -------------------------------------------------------------

    Route::controller(Delivery::class)->group(function () {
        // Delivery Man Page
        Route::get('/crm/delivery-man', 'index')->name('delivery-man.index');
        // Create Delivery Man Page
        Route::get('/crm/create-delivery-man', 'create')->name('delivery-man.create');
        // Store Delivery Man Page
        Route::post('/crm/store-delivery-man', 'store')->name('delivery-man.store');
        // View Delivery Man Page
        Route::get('/crm/view-delivery-man/{id}', 'view')->name('delivery-man.view');
        // Edit Delivery Man Page
        Route::get('/crm/edit-delivery-man/{id}', 'edit')->name('delivery-man.edit');
        // Update Delivery Man Page
        Route::put('/crm/update-delivery-man/{id}', 'update')->name('delivery-man.update');
        // Delete Delivery Man Page
        Route::delete('/crm/delete-delivery-man/{id}', 'delete')->name('delivery-man.delete');
    });

    Route::controller(SalesPersonController::class)->group(function () {
        // Sales Person Page
        Route::get('/crm/sales-person', 'index')->name('sales-person.index');
        // Create Sales Person Page
        Route::get('/crm/create-sales-person', 'create')->name('sales-person.create');
        // Store Sales Person Page
        Route::post('/crm/store-sales-person', 'store')->name('sales-person.store');
        // View Sales Person Page
        Route::get('/crm/view-sales-person/{id}', 'view')->name('sales-person.view');
        // Edit Sales Person Page
        Route::get('/crm/edit-sales-person/{id}', 'edit')->name('sales-person.edit');
        // Update Sales Person Page
        Route::put('/crm/update-sales-person/{id}', 'update')->name('sales-person.update');
        // Delete Sales Person Page
        Route::delete('/crm/delete-sales-person/{id}', 'delete')->name('sales-person.delete');
        // Sales Person Task Page
        Route::get('/crm/sales-person-task', 'task')->name('sales-person.task');
        // Sales Person Task Page
        Route::get('/crm/sales-person-visit', 'visit')->name('sales-person.visit');
        // Sales Person Visit Detail Page
        Route::get('/crm/sales-person-visit-detail/{id}', 'visitDetail')->name('sales-person.visit-detail');
    });

    // Delivery board: assign, track, update status and settle COD for e-commerce orders
    Route::get('/crm/delivery-order', [\App\Http\Controllers\DeliveryBoardController::class, 'index'])->name('delivery.order');
    Route::post('/crm/delivery-order/{id}/status', [\App\Http\Controllers\DeliveryBoardController::class, 'updateStatus'])->name('delivery.order-status');
    Route::post('/crm/delivery-order/{id}/goods-back', [\App\Http\Controllers\DeliveryBoardController::class, 'goodsBack'])->name('delivery.goods-back');
    Route::post('/crm/delivery-order/{id}/cash', [\App\Http\Controllers\DeliveryBoardController::class, 'recordCash'])->name('delivery.cod-collect');
    Route::post('/crm/delivery-order-settle', [\App\Http\Controllers\DeliveryBoardController::class, 'settle'])->name('delivery.cod-settle');
    // The old static detail / task pages now open the board
    Route::get('/crm/delivery-order-detail', fn () => redirect()->route('delivery.order'))->name('delivery.detail');
    Route::get('/crm/delivery-order-tasks', fn () => redirect()->route('delivery.order', ['stage' => 'active']))->name('delivery.task');

    // ------------------------------------------------------------ Sales Reports Page -------------------------------------------------------------

    // Sales Reports Page
    Route::controller(SaleReportController::class)->group(function () {
        Route::get('/crm/sales-report', 'index')->name('sales-reports.index');
        Route::get('/crm/lead-conversion-report', 'leadConversion')->name('lead-conversion-report.index');
    });

    // Operations reports: service completed, pending, delayed, engineer/employee performance, spare usage, stock ageing, damaged stock
    // Financial reports: P&L, outstanding & debtors, AMC billing, stock value, company expenses
    Route::get('/crm/financial-reports', [\App\Http\Controllers\FinanceReportController::class, 'index'])->name('financial-reports.index');
    Route::post('/crm/financial-reports/expenses', [\App\Http\Controllers\FinanceReportController::class, 'storeExpense'])->name('financial-reports.expense-store');
    Route::delete('/crm/financial-reports/expenses/{expense}', [\App\Http\Controllers\FinanceReportController::class, 'destroyExpense'])->name('financial-reports.expense-delete');

    Route::get('/crm/operations-reports', [\App\Http\Controllers\OperationsReportController::class, 'index'])->name('operations-reports.index');
    // Sales commission: calculation from closed quotations and payout tracking
    Route::get('/crm/sales-commissions', [\App\Http\Controllers\SalesCommissionController::class, 'index'])->name('sales-commissions.index');
    Route::post('/crm/sales-commissions/rate', [\App\Http\Controllers\SalesCommissionController::class, 'updateRate'])->name('sales-commissions.rate');
    Route::post('/crm/sales-commissions/payout', [\App\Http\Controllers\SalesCommissionController::class, 'payout'])->name('sales-commissions.payout');

    // ------------------------------------------------------------ Leads Page -------------------------------------------------------------

    Route::controller(LeadController::class)->group(function () {
        // Leads Page
        Route::get('/crm/leads', 'index')->name('leads.index');
        // Create Leads Page
        Route::get('/crm/create-leads', 'create')->name('leads.create');
        // Store Leads Page
        Route::post('/crm/store-leads', 'store')->name('leads.store');
        // View Leads Page
        Route::get('/crm/view-leads/{id}', 'view')->name('leads.view');
        // Edit Leads Page
        Route::get('/crm/edit-leads/{id}', 'edit')->name('leads.edit');
        // Update Leads Page
        Route::put('/crm/update-leads/{id}', 'update')->name('leads.update');
        // Assign Sales Person to Lead
        Route::put('/crm/leads/{id}/assign', 'assignStaff')->name('leads.assign');
        // Update Lead Status
        Route::put('/crm/leads/{id}/status', 'updateStatus')->name('leads.update-status');
        // Delete Leads Page
        Route::delete('/crm/delete-leads/{id}', 'delete')->name('leads.delete');

        Route::get('/search-customers', 'searchCustomers')->name('leads.search-customers');

    });

    // ------------------------------------------------------------ Audit Page -------------------------------------------------------------

    Route::controller(AuditWebController::class)->group(function () {
        Route::get('/crm/audits', 'index')->name('audit.index');
        Route::get('/crm/audits/create', 'create')->name('audit.create');
        Route::post('/crm/audits/store', 'store')->name('audit.store');
        Route::get('/crm/audits/sample-excel', 'downloadSampleExcel')->name('audit.device.sample-excel');
        Route::get('/crm/audits/{id}', 'view')->name('audit.view');
        Route::get('/crm/audits/{id}/download-pdf', 'downloadPdf')->name('audit.downloadPdf');
        Route::post('/crm/audits/{id}/submit', 'submit')->name('audit.submit');
        Route::put('/crm/audits/{id}/status', 'updateStatus')->name('audit.status');
        Route::get('/crm/audits/{auditId}/add-device', 'addDevice')->name('audit.device.add');
        Route::post('/crm/audits/{auditId}/devices', 'storeDevice')->name('audit.device.store');
        Route::post('/crm/audits/{auditId}/import-excel', 'importDevicesExcel')->name('audit.device.import-excel');
        Route::delete('/crm/audits/{auditId}/devices/{deviceId}', 'deleteDevice')->name('audit.device.delete');
        Route::put('/crm/audits/{auditId}/devices/{deviceId}', 'updateDevice')->name('audit.device.update');
    });

    // ------------------------------------------------------------ Follow Up Page -------------------------------------------------------------

    Route::controller(FollowUpController::class)->group(function () {
        // Follow Up Page
        Route::get('/crm/follow-up', 'index')->name('follow-up.index');
        // Create Follow Up Page
        Route::get('/crm/create-follow-up', 'create')->name('follow-up.create');
        // Store Follow Up Page
        Route::post('/crm/store-follow-up', 'store')->name('follow-up.store');
        // View Follow Up Page
        Route::get('/crm/view-follow-up/{id}', 'view')->name('follow-up.view-page');
        // Edit Follow Up Page
        Route::get('/crm/edit-follow-up/{id}', 'edit')->name('follow-up.edit');
        // Update Follow Up Page
        Route::put('/crm/update-follow-up/{id}', 'update')->name('follow-up.update');
        // Delete Follow Up Page
        Route::delete('/crm/delete-follow-up/{id}', 'delete')->name('follow-up.delete');
        // Fetch leads Data
        Route::get('/crm/fetch-leads/{id}', [FollowUpController::class, 'fetchLeads'])->name('follow-up.fetch-leads');
    });

    // ------------------------------------------------------------ Meets Pages -------------------------------------------------------------

    Route::controller(MeetController::class)->group(function () {
        // Meet Page
        Route::get('/crm/meets', 'index')->name('meets.index');
        // Create Meet Page
        Route::get('/crm/create-meets', 'create')->name('meets.create');
        // Store Meet Page
        Route::post('/crm/store-meets', 'store')->name('meets.store');
        // View Meet Page
        Route::get('/crm/view-meets/{id}', 'view')->name('meets.view');
        // Edit Meet Page
        Route::get('/crm/edit-meets/{id}', 'edit')->name('meets.edit');
        // Update Meet Page
        Route::put('/crm/update-meets/{id}', 'update')->name('meets.update');
        // Delete Meet Page
        Route::delete('/crm/delete-meets/{id}', 'delete')->name('meets.delete');
        // Fetch leads Data
        Route::get('/crm/fetch-client/{id}', 'fetchClient')->name('fetch-client.view');
    });

    // ------------------------------------------------------------ Quotation Page -------------------------------------------------------------

    Route::controller(QuotationController::class)->group(function () {
        Route::get('/crm/quotation', 'index')->name('quotation.index');
        // Create Quotation Page
        Route::get('/crm/create-quotation', 'create')->name('quotation.create');
        // Store Quotation Page
        Route::post('/crm/store-quotation', 'store')->name('quotation.store');
        // View Quotation Page
        Route::get('/crm/view-quotation/{id}', 'view')->name('quotation.view');
        // Edit Quotation Page
        Route::get('/crm/edit-quotation/{id}', 'edit')->name('quotation.edit');
        // Update Quotation Page
        Route::put('/crm/update-quotation/{id}', 'update')->name('quotation.update');
        // Delete Quotation Page
        Route::delete('/crm/delete-quotation/{id}', 'delete')->name('quotation.delete');

        // Update Status
        Route::put('/crm/quotation/{id}/update-status', 'updateStatus')->name('quotation.updateStatus');
        Route::post('/crm/quotation/{id}/send', 'sendToCustomer')->name('quotation.send');
        Route::post('/crm/quotation/{id}/message', 'storeMessage')->name('quotation.message.store');
        Route::get('/crm/quotation/{id}/download-pdf', 'downloadPdf')->name('quotation.downloadPdf');
        Route::post('/crm/quotation/{id}/customer-po', 'uploadCustomerPo')->name('quotation.customer-po.upload');
        Route::get('/crm/quotation/{id}/barcodes', 'printBarcodes')->name('quotation.barcodes.print');
        Route::get('/crm/quotation/{id}/barcodes/pdf', 'downloadBarcodesPdf')->name('quotation.barcodes.pdf');
        Route::get('/crm/quotation/{id}/barcodes/word', 'downloadBarcodesWord')->name('quotation.barcodes.word');
        Route::get('/crm/quotation/products/{productId}/download-barcode', 'downloadProductBarcode')->name('quotation.product.barcode.download');

        // Product Management Routes
        Route::post('/crm/quotation/products/store', 'storeProduct')->name('quotation.products.store');
        Route::put('/crm/quotation/products/{id}', 'updateProduct')->name('quotation.products.update');
        Route::delete('/crm/quotation/products/{id}', 'deleteProduct')->name('quotation.products.delete');
        Route::post('/crm/quotation/update-amc-plan', 'storeOrUpdateAmcDetail')->name('quotation.update.amc.plan');

        Route::post('/crm/quotation/amc/store', 'storeOrUpdateAmcDetail')->name('quotation.amc.store');

        // Engineer Assignment Routes
        Route::post('/crm/quotation/assign-engineer', 'assignEngineer')->name('quotation.assign-engineer');
        // Generate Invoice from Quotation
        Route::get('/crm/quotation/{id}/generate-invoice', 'generateInvoice')->name('quotation.generateInvoice');
        Route::post('/crm/quotation/{id}/store-invoice', 'storeInvoice')->name('quotation.storeInvoice');
        Route::get('/crm/quotation/{id}/edit-invoice', 'generateInvoice')->name('quotation.editInvoice');
        Route::get('/crm/quotation/{id}/view-invoice', 'viewInvoice')->name('quotation.viewInvoice');
    });

    Route::prefix('/crm')->group(function () {
        // ------------------------------------------------------------ AMC Plans Page -------------------------------------------------------------
        Route::controller(AmcController::class)->group(function () {
            Route::get('/amc-plans', 'index')->name('amc-plans.index');
            Route::get('/create-amc-plans', 'create')->name('amc-plan.create');
            Route::post('/store-amc-plans', 'store')->name('amc-plan.store');
            Route::get('/edit-amc-plans/{id}', 'edit')->name('amc-plan.edit');
            Route::put('/update-amc-plans/{id}', 'update')->name('amc-plan.update');
            Route::delete('/delete-amc-plans{id}', 'delete')->name('amc-plan.delete');

            // Covered Items Page
            Route::get('/covered-items', 'coveredItems')->name('covered-items.index');
            Route::get('/create-covered-items', 'createCoveredItems')->name('covered-items.create');
            Route::post('/store-covered-items', 'storeCoveredItems')->name('covered-items.store');
            Route::get('/edit-covered-items/{id}', 'editCoveredItems')->name('covered-items.edit');
            Route::put('/update-covered-items/{id}', 'updateCoveredItems')->name('covered-items.update');
            Route::delete('/delete-covered-items/{id}', 'deleteCoveredItems')->name('covered-items.delete');

            // Covered Items Page
            Route::get('/device-specific-diagnosis', 'deviceSpecificDiagnosis')->name('device-specific-diagnosis.index');
            Route::get('/create-device-specific-diagnosis', 'createDeviceSpecificDiagnosis')->name('device-specific-diagnosis.create');
            Route::post('/store-device-specific-diagnosis', 'storeDeviceSpecificDiagnosis')->name('device-specific-diagnosis.store');
            Route::get('/edit-device-specific-diagnosis/{id}', 'editDeviceSpecificDiagnosis')->name('device-specific-diagnosis.edit');
            Route::put('/update-device-specific-diagnosis/{id}', 'updateDeviceSpecificDiagnosis')->name('device-specific-diagnosis.update');
            Route::delete('/delete-device-specific-diagnosis/{id}', 'deleteDeviceSpecificDiagnosis')->name('device-specific-diagnosis.delete');

            // AJAX endpoint to fetch diagnosis list
            Route::get('/get-diagnosis-list/{id?}', 'getDiagnosisList')->name('get-diagnosis-list');

            // Active AMC Page
            Route::get('/amcs-list', 'listAmcRequests')->name('amcs-lists.index');
            Route::get('/amcs-request/{id}/edit', 'editAmcsRequest')->name('amcs-request.edit');
            Route::put('/amcs-request/{id}', 'updateAmcsRequest')->name('amcs-request.update');
            Route::get('/amcs-unread-count', function (\App\Services\AmcUnreadService $unread) {
                return response()->json(['amcs' => $unread->count()])->header('Cache-Control', 'no-store');
            })->middleware('auth:staff_web')->name('amcs-lists.unread-count');
            Route::delete('/amcs-request/{id}', 'deleteAmcsRequest')->name('amcs-request.delete');
            Route::get('/amcs-request/{id}', 'viewAmcsRequest')->name('amcs-request.view');
            // Add device / upgrade / renew an AMC
            Route::post('/amcs-request/{id}/add-device', [\App\Http\Controllers\AmcLifecycleController::class, 'addDevice'])->name('amcs-request.add-device');
            Route::post('/amcs-request/{id}/upgrade', [\App\Http\Controllers\AmcLifecycleController::class, 'upgrade'])->name('amcs-request.upgrade');
            Route::post('/amcs-request/{id}/renew', [\App\Http\Controllers\AmcLifecycleController::class, 'renew'])->name('amcs-request.renew');
            Route::post('/amcs-request/ticket-status/{id}', 'updateTicketStatus')->name('amcs-request.ticket-status');
            // Reschedule AMC
            Route::post('/amcs-request/reschedule', 'rescheduleAmcRequest')->name('amcs-request.reschedule');
        });
    });

    // ------------------------------------------------------------ AMC Services Page (Active AMC Services) -------------------------------------------------------------

    Route::controller(AmcServicesController::class)->group(function () {
        // AMC visit schedule board (quarterly / periodic maintenance visits)
        Route::get('/crm/amc-services', 'index')->name('amc-services.index');
        // Old single-service links now open the AMC contract
        Route::get('/crm/view-amc-service/{id}', 'view')->name('amc-services.view');
        Route::get('/crm/edit-amc-service/{id}', 'edit')->name('amc-services.edit');
        // Assign an onsite engineer to one AMC visit
        Route::post('/crm/amc-service-assign-visit-engineer', 'assignVisitEngineer')->name('amc-services.assign-visit-engineer');
        // Complete a visit with its maintenance report
        Route::post('/crm/amc-service-visits/{id}/complete', 'completeVisit')->name('amc-services.complete-visit');
        // Breakdown request raised by staff for an AMC device
        Route::post('/crm/amcs-request/{amcId}/breakdown-request', 'storeBreakdownRequest')->name('amcs-request.store-breakdown');
    });

    // ------------------------------------------------------------ Service Request Page -------------------------------------------------------------

    Route::controller(ServiceRequestController::class)->group(function () {
        // Service Request Page
        Route::get('/crm/service-request', 'index')->name('service-request.index');

        // Create Service Request Page
        // Route::get('/crm/create-service-request', 'create')->name('service-request.create-servies');
        // View Service Request Page
        // Route::get('/crm/view-service-request/{id}', 'viewServiceRequest')->name('service-request.view-quick-service-request);
        // Edit Service Request Page
        // Route::get('/crm/edit-service-request', 'edit')->name('service-request.edit-service');

        // Quick Service Request Create
        Route::get('/crm/create-request', 'createQuickServiceRequest')->name('quick-service-requests.create');
        // Quick Service Request Store
        Route::post('/crm/store-request', 'storeQuickServiceRequest')->name('quick-service-requests.store');
        // Installation Service Request
        Route::get('/crm/create-installation-request', 'createInstallationServiceRequest')->name('installation-service-requests.create');
        Route::post('/crm/store-installation-request', 'storeInstallationServiceRequest')->name('installation-service-requests.store');
        // Repairing Service Request
        Route::get('/crm/create-repairing-request', 'createRepairingServiceRequest')->name('repairing-service-requests.create');
        Route::post('/crm/store-repairing-request', 'storeRepairingServiceRequest')->name('repairing-service-requests.store');
        // Get Customer Addresses by Email (AJAX)
        Route::get('/crm/get-customer-addresses', 'getCustomerAddresses')->name('customer.addresses');
        // Quick Service Request View
        Route::get('/crm/service-request/view-service-request/{id}', 'viewQuickServiceRequest')->name('service-request.view-quick-service-request');
        // Quick Service Request Edit
        Route::get('/crm/service-request/edit-service-request/{id}/{service_type}', 'editQuickServiceRequest')->name('service-request.edit-quick-service-request');
        // Quick Service Request Update
        Route::put('/crm/service-request/update-service-request/{id}/{service_type}', 'updateQuickServiceRequest')->name('service-request.update-quick-service-request');
        // Submit Diagnosis for Pickup Product
        Route::post('/crm/service-request/submit-diagnosis', 'submitDiagnosis')->name('service-request.submit-diagnosis');
        // Admin Stock In Hand Approval
        Route::post('/crm/service-request/admin-stock-in-hand-approval', 'adminStockInHandApproval')->name('service-request.admin-stock-in-hand-approval');
        // Assign Part To Person (Engineer/Delivery Man)
        Route::post('/crm/service-request/assign-part-to-person', 'assignPartToPerson')->name('service-request.assign-part-to-person');

        // Delete Section For All the Service Request
        Route::delete('/crm/service-request/destroy-service-request/{id}', 'destroyQuickServiceRequest')->name('service-request.destroy-quick-service-request');

        //
        Route::post('/crm/service-request/assign-quick-service-remote-engineer', 'assignQuickServiceRemoteEngineer')->name('service-request.assign-quick-service-remote-engineer');
        Route::post('/crm/service-request/assign-quick-service-engineer', 'assignQuickServiceEngineer')->name('service-request.assign-quick-service-engineer');

        // Assign Pickup for Quick Service Request
        Route::post('/crm/service-request/assign-pickup', 'assignPickup')->name('service-request.assign-pickup');
        Route::post('/crm/service-request/pickup-admin-action', 'pickupAdminAction')->name('service-request.pickup-admin-action');
        Route::post('/crm/service-request/pickup-received', 'pickupReceived')->name('service-request.pickup-received');
        Route::post('/crm/service-request/assign-return', 'assignReturn')->name('service-request.assign-return');
        Route::post('/crm/service-request/return-picked', 'returnPicked')->name('service-request.return-picked');

        // Change / cancel a return, record the reinstallation
        Route::post('/crm/service-request/returns/{return}/change', [\App\Http\Controllers\DeviceReturnController::class, 'change'])->name('service-request.return-change');
        Route::post('/crm/service-request/returns/{return}/cancel', [\App\Http\Controllers\DeviceReturnController::class, 'cancel'])->name('service-request.return-cancel');
        Route::post('/crm/service-request/returns/{return}/installation', [\App\Http\Controllers\DeviceReturnController::class, 'installation'])->name('service-request.return-installation');

        // Mark part as picked from warehouse
        Route::post('/crm/service-request/part-picked', 'partPicked')->name('service-request.part-picked');
        Route::post('/crm/service-request/{request_id}/products/{product_id}/record-part-usage', 'recordPartUsage')->name('service-request.record-part-usage');

        // Amc Service Request Create
        Route::get('/crm/create-amc-request', 'createAmcServiceRequest')->name('amc-service-requests.create');
        // Amc Service Request Store
        Route::post('/crm/store-amc-request', 'storeAmcServiceRequest')->name('amc-service-requests.store');
        // Amc Service Request View
        Route::get('/crm/service-request/view-amc-service-request/{id}', 'viewAmcServiceRequest')->name('service-request.view-amc-service-request');
        // Amc Service Request Edit
        Route::get('/crm/service-request/edit-amc-service-request/{id}/{service_type}', 'editAmcServiceRequest')->name('service-request.edit-amc-service-request');
        // Amc Service Request Update
        Route::put('/crm/service-request/update-amc-service-request/{id}', 'updateAmcServiceRequest')->name('service-request.update-amc-service-request');

        // AMC Request CRUD Routes
        // Create AMC Request Page
        // Route::get('/crm/create-amc-request', 'create_amc')->name('service-request.create-amc');
        // Store AMC Request
        // Route::post('/crm/store-amc-request', 'store_amc')->name('service-request.store-amc');
        // View AMC Request Page
        // Route::get('/crm/view-amc-request/{id}', 'view_amc')->name('service-request.view-amc');
        // Edit AMC Request Page
        // Route::get('/crm/edit-amc-request/{id}', 'edit_amc')->name('service-request.edit-amc');
        // Update AMC Request
        // Route::put('/crm/update-amc-request/{id}', 'update_amc')->name('service-request.update-amc');
        // Delete AMC Request
        // Route::delete('/crm/delete-amc-request/{id}', 'destroy_amc')->name('service-request.delete-amc');
        // Get AMC Plan Details (AJAX)
        // Route::get('/crm/get-amc-plan/{id}', 'getAmcPlanDetails')->name('service-request.get-amc-plan');
        // Assign Engineer to AMC
        Route::post('/crm/assign-amc-engineer', 'assignEngineer')->name('service-request.assign-engineer');

        // Non-AMC Request CRUD Routes
        // Create Non-AMC Request Page
        Route::get('/crm/create-non-amc-request', 'create_non_amc')->name('service-request.create-non-amc');
        // Store Non-AMC Request
        Route::post('/crm/store-non-amc-request', 'store_non_amc')->name('service-request.store-non-amc');
        // View Non-AMC Request Page
        Route::get('/crm/view-non-amc-request/{id}', 'view_non_amc')->name('service-request.view-non-amc');
        // Edit Non-AMC Request Page
        Route::get('/crm/edit-non-amc-request/{id}', 'edit_non_amc')->name('service-request.edit-non-amc');
        // Update Non-AMC Request
        Route::put('/crm/update-non-amc-request/{id}', 'update_non_amc')->name('service-request.update-non-amc');
        // Delete Non-AMC Request
        Route::delete('/crm/delete-non-amc-request/{id}', 'destroy_non_amc')->name('service-request.delete-non-amc');
        // Assign Engineer to Non-AMC
        // Route::post('/crm/assign-non-amc-engineer', 'assignNonAmcEngineer')->name('service-request.assign-non-amc-engineer');
    });

    // ------------------------------------------------------------ In-house Repair Estimates (diagnosis -> estimate -> customer approval -> repair completed) ---------
    Route::controller(\App\Http\Controllers\RepairEstimateController::class)->group(function () {
        Route::post("/crm/service-request/repair-estimates", "store")->name("service-request.repair-estimate-store");
        Route::post("/crm/service-request/repair-estimates/{id}/send", "send")->name("service-request.repair-estimate-send");
        Route::post("/crm/service-request/repair-estimates/{id}/customer-decision", "recordApproval")->name("service-request.repair-estimate-approval");
        Route::post("/crm/service-request/repair-estimates/{id}/cancel", "cancel")->name("service-request.repair-estimate-cancel");
        Route::post("/crm/service-request/repair-estimates/{id}/complete-repair", "completeRepair")->name("service-request.repair-estimate-complete");
        Route::get("/crm/service-request/repair-estimates/{id}/print", "print")->name("service-request.repair-estimate-print");
        Route::post("/crm/service-request/repair-estimates/{id}/quality-check", "qualityCheck")->name("service-request.repair-estimate-qc");
        Route::post("/crm/service-request/products/{productId}/workshop-engineer", "assignWorkshopEngineer")->name("service-request.repair-assign-engineer");
        Route::post("/crm/service-request/products/{productId}/release-without-repair", "releaseWithoutRepair")->name("service-request.repair-release");
    });

    Route::controller(\App\Http\Controllers\JobSheetController::class)->group(function () {
        Route::get('/crm/service-request/{id}/job-sheet', 'show')->name('service-request.job-sheet');
        Route::post('/crm/service-request/{id}/products/{product_id}/work-performed', 'saveWorkPerformed')->name('service-request.work-performed');
        Route::post('/crm/service-request/{id}/products/{product_id}/recommendation', 'saveRecommendation')->name('service-request.recommendation');
    });

    // ------------------------------------------------------------ Track Request Page -------------------------------------------------------------

    Route::controller(TrackRequestController::class)->group(function () {
        // Track Request Page
        Route::get('/crm/track-request', 'index')->name('track-request.index');
        Route::post('/crm/track-request', 'track')->name('track-request.track');
    });

    // ------------------------------------------------------------ Case Transfer Page -------------------------------------------------------------

    Route::controller(CaseTransferController::class)->group(function () {
        // Case Transfer Page
        Route::get('/crm/case-transfer', 'index')->name('case-transfer.index');
        // Create Case Transfer Page
        Route::get('/crm/create-case-transfer', 'create')->name('case-transfer.create');
        // Store Case Transfer Request
        Route::post('/crm/create-case-transfer', 'store')->name('case-transfer.store');
        // View Case Transfer Page
        Route::get('/crm/view-case-transfer/{id}', 'view')->name('case-transfer.view');
        // Approve Case Transfer
        Route::post('/crm/approve-case-transfer/{id}', 'approve')->name('case-transfer.approve');
        Route::post('/crm/reject-case-transfer/{id}', 'reject')->name('case-transfer.reject');
    });

    // View Case Transfer Page (duplicate route removed)

    // ------------------------------------------------------------ Call Logs Page -------------------------------------------------------------

    Route::controller(CallLogController::class)->group(function () {
        // Call Logs Page
        Route::get('/crm/call-logs', 'index')->name('call-logs.index');
        // View Logs Page
        Route::get('/crm/view-call-logs/{id}', 'view')->name('call-logs.view');
        Route::post('/crm/call-logs', 'store')->name('call-logs.store');
        Route::put('/crm/call-logs/{id}', 'update')->name('call-logs.update');
    });

    // ------------------------------------------------------------ Activity Logs Page -------------------------------------------------------------

    Route::controller(ActivityLogController::class)->group(function () {
        // Activity Logs Page
        Route::get('/crm/activity-logs', 'index')->name('activity-logs.index');
    });

    Route::prefix('/crm')->group(function () {
        // ------------------------------------------------------------ Pincodes Page -------------------------------------------------------------
        Route::controller(PincodeController::class)->group(function () {
            Route::get('/manage-pincodes', 'index')->name('pincodes.index');
            Route::get('/create-manage-pincodes', 'create')->name('pincodes.create');
            Route::post('/store-manage-pincodes', 'store')->name('pincodes.store');
            Route::get('/edit-manage-pincodes/{id}', 'edit')->name('pincodes.edit');
            Route::put('/update-manage-pincodes/{id}', 'update')->name('pincodes.update');
            Route::delete('/delete-manage-pincode/{id}', 'delete')->name('pincodes.delete');
        });
    });

    // ------------------------------------------------------------ Pickup Requests Page -------------------------------------------------------------

    Route::controller(PickupRequestController::class)->group(function () {
        // Pickup Requests Page
        Route::get('/crm/pickup-requests', 'index')->name('pickup-requests.index');
        // View Request Page
        Route::get('/crm/view-pickup-requests/{id}', 'view')->name('pickup-requests.view');
        // Record / update the earthing check of the picked-up device
        Route::post('/crm/view-pickup-requests/{id}/earthing-check', 'saveEarthingCheck')->whereNumber('id')->name('pickup-requests.earthing-check');
    });

    // ------------------------------------------------------------ View Jobs Page -------------------------------------------------------------

    Route::controller(JobController::class)->group(function () {
        // View Jobs Page
        Route::get('/crm/jobs', 'index')->name('jobs.index');
        // Create Jobs Page
        Route::get('/crm/create-job', 'create')->name('jobs.create');
        // Store Job Page
        Route::post('/crm/store-jobs', 'store')->name('jobs.store');
        // View Job Page
        Route::get('/crm/view-jobs/{id}', 'view')->name('jobs.view');
        // Edit Job Page
        Route::get('/crm/edit-jobs/{id}', 'edit')->name('jobs.edit');
        // Update Job Page
        Route::put('/crm/update-jobs/{id}', 'update')->name('jobs.update');
        // Delete Job Page
        Route::delete('/crm/delete-jobs/{id}', 'delete')->name('jobs.delete');
        // Delete Device
        Route::delete('/crm/delete-device/{id}', 'deleteDevice')->name('jobs.deleteDevice');
        // Bulk Delete Devices
        Route::post('/crm/bulk-delete-devices', 'bulkDeleteDevices')->name('jobs.bulkDeleteDevices');
        // Assign Job to Engineer
        Route::post('/crm/assign-job', 'assignJob')->name('jobs.assignJob');
        // Bulk Delete Jobs
        Route::post('/crm/bulk-delete-jobs', 'bulkDeleteJobs')->name('jobs.bulkDeleteJobs');
    });

    // ------------------------------------------------------------ Assigned Jobs Page -------------------------------------------------------------

    Route::controller(AssignedJobController::class)->group(function () {
        // Assigned Jobs Page
        Route::get('/crm/assigned-jobs', 'index')->name('assigned-jobs.index');
        // View Assigned Jobs Page
        Route::get('/crm/view-assigned-job/{id}', 'view')->name('assigned-jobs.view');
        // Diagnose Page 
        Route::get('/crm/diagnose-assigned-jobs/{id}/{remote_support_id}', 'diagnose')->name('assigned-jobs.diagnose');
        // Start Diagnose 
        Route::post('/crm/start-diagnose/{id}/{step}/{remote_support_id}', 'startDiagnose')->name('assigned-jobs.startDiagnose');
        Route::post('/crm/assigned-jobs/{id}/note', 'addNote')->name('assigned-jobs.note');
        // Edit Assigned Jobs Page
        Route::get('/crm/edit-assigned-jobs/{id}', 'edit')->name('assigned-jobs.edit');
        // Update Assigned Jobs Page
        Route::put('/crm/update-assigned-jobs/{id}', 'update')->name('assigned-jobs.update');
        // Delete Assigned Jobs Page
        Route::delete('/crm/delete-assigned-jobs/{id}', 'delete')->name('assigned-jobs.delete');

        // Workflow Operations
        Route::post('/crm/assigned-jobs/{id}/start-job', 'startJob')->name('assigned-jobs.startJob');
        Route::post('/crm/assigned-jobs/{id}/perform-diagnosis', 'performDiagnosis')->name('assigned-jobs.performDiagnosis');
        Route::post('/crm/assigned-jobs/{id}/take-action', 'takeAction')->name('assigned-jobs.takeAction');
        Route::post('/crm/assigned-jobs/{id}/complete-job', 'completeJob')->name('assigned-jobs.completeJob');
        Route::post('/crm/assigned-jobs/{id}/escalate', 'escalateToOnSite')->name('assigned-jobs.escalate');
    });

    // ------------------------------------------------------------ Field Issues Page -------------------------------------------------------------

    Route::controller(FieldIssuesController::class)->group(function () {
        // Field Issues Page
        Route::get('/crm/field-issues', 'index')->name('field-issues.index');
        // View Field Issues Page
        Route::get('/crm/view-field-issues/{id}', 'view')->name('field-issues.view');
        // Edit Field Issues Page
        Route::get('/crm/edit-field-issues/{id}', 'edit')->name('field-issues.edit');
        // Create Field Issue
        Route::post('/crm/field-issues', 'store')->name('field-issues.store');
        // Update Field Issue
        Route::put('/crm/field-issues/{id}', 'update')->name('field-issues.update');
        // Delete Field Issue
        Route::delete('/crm/field-issues/{id}', 'destroy')->name('field-issues.destroy');
        // Assign Engineer to Field Issue Solved 
        Route::post('/crm/field-issues/field-issue-solved', 'fieldIssueSolution')->name('field-issues.solve');
    });

    // ------------------------------------------------------------ Spare Parts Page -------------------------------------------------------------

    Route::controller(SparePartController::class)->group(function () {
        // Spare Parts Requests Page
        Route::get('/crm/spare-parts-requests', 'index')->name('spare-parts-requests.index');
        // View Parts Requests Page
        Route::get('/crm/spare-parts-requests/{id}', 'view')->name('spare-parts-requests.view');
        // Admin Approval/Rejection
        Route::put('/crm/spare-parts-requests/{id}/admin-approval', 'adminApproval')->name('spare-parts.admin-approval');
        // Warehouse Approval/Rejection
        Route::put('/crm/spare-parts-requests/{id}/warehouse-approval', 'warehouseApproval')->name('spare-parts.warehouse-approval');
        // Picked by Engineer
        Route::put('/crm/spare-parts-requests/{id}/picked', 'picked')->name('spare-parts.picked');
        // Quotation to customer, customer decision, payment, warehouse issuance
        Route::post('/crm/spare-parts-requests/{id}/quote', 'sendQuote')->name('spare-parts.quote');
        Route::post('/crm/spare-parts-requests/{id}/customer-decision', 'customerDecision')->name('spare-parts.customer-decision');
        Route::post('/crm/spare-parts-requests/{id}/payment', 'confirmPayment')->name('spare-parts.payment');
        Route::post('/crm/spare-parts-requests/{id}/issue', 'issue')->name('spare-parts.issue');
    });

    // ------------------------------------------------------------ Assign Products Page -------------------------------------------------------------

    Route::controller(InHandProductController::class)->group(function () {
        // In Hand Products Page
        Route::get('/crm/in-hand-products', 'index')->name('in-hand-products.index');
        // View In Hand Products Page
        Route::get('/crm/view-in-hand-products', 'view')->name('assign-products.view');
    });

    // ------------------------------------------------------------ Assign Products Page -------------------------------------------------------------

    Route::controller(SupportTicketController::class)->group(function () {
        // Support Ticket Page
        Route::get('/crm/support-ticket', 'index')->name('support-ticket.index');
        // View Support Ticket Page
        Route::get('/crm/view-support-ticket/{id}', 'view')->name('support-ticket.view');
    });

    // ------------------------------------------------------------ Assign Products Page -------------------------------------------------------------

    Route::controller(InvoiceController::class)->group(function () {
        // Invoice Page
        Route::get('/crm/invoice', 'index')->name('invoice.index');
        // Service Request Quotation Invoice
        Route::get('/crm/invoice/service-request/{id}', 'viewServiceRequestInvoice')->name('invoice.service-request');
    });

    // *******************************************************************************************************************************************************
    // *******************************************************************************************************************************************************
    // ********************************************************************      Customer App Section       **************************************************
    // *******************************************************************************************************************************************************
    // *******************************************************************************************************************************************************

    Route::controller(QuickServiceController::class)->group(function () {
        // Quick Services Page
        Route::get('crm/quick-services', 'index')->name('quick-services.index');
        // Create Quick Services Page
        Route::get('crm/create-quick-services', 'create')->name('quick-services.create');
        // Store Quick Services Page
        Route::post('crm/quick-services', 'store')->name('quick-services.store');
        // Edit Quick Services Page
        Route::get('crm/edit-quick-services/{id}', 'edit')->name('quick-services.edit');
        // Route::get('/quick-services/{id}/edit', 'edit')->name('quick-services.edit');
        // Update Quick Services Page
        Route::put('crm/quick-services/{id}', 'update')->name('quick-services.update');
        // Delete Quick Services Page
        Route::delete('crm/quick-services/{id}', 'destroy')->name('quick-services.destroy');
    });

    // ------------------------------------------------------------ Quick Service Requests -------------------------------------------------------------

    Route::controller(QuickServiceRequestController::class)->group(function () {
        // Quick Service Requests Index Page
        Route::get('crm/quick-service-requests', 'index')->name('quick-service-requests.index');
        // View Quick Service Request Page
        Route::get('crm/quick-service-requests/{id}', 'view')->name('quick-service-requests.view');
        // Edit Quick Service Request Page
        Route::get('crm/quick-service-requests/{id}/edit', 'edit')->name('quick-service-requests.edit');
        // Update Quick Service Request
        Route::put('crm/quick-service-requests/{id}', 'update')->name('quick-service-requests.update');
        // Delete Quick Service Request
        Route::delete('crm/quick-service-requests/{id}', 'destroy')->name('quick-service-requests.destroy');
        // Assign Engineer to Quick Service Request
        Route::post('crm/quick-service-requests/assign-engineer', 'assignEngineer')->name('quick-service-requests.assign-engineer');
    });
// *******************************************************************************************************************************************************
    // Round 5 (checklist): field staff tracking, alerts, access restrictions, finance, AMC, reports ...
    // *******************************************************************************************************************************************************
    Route::get('crm/staff-tracking', [\App\Http\Controllers\StaffTrackingController::class, 'index'])->name('staff-tracking.index');
    Route::get('crm/staff-tracking/data', [\App\Http\Controllers\StaffTrackingController::class, 'data'])->name('staff-tracking.data');
    Route::get('crm/alerts', [\App\Http\Controllers\AlertCenterController::class, 'index'])->name('alerts.index');
    Route::post('crm/alerts/run', [\App\Http\Controllers\AlertCenterController::class, 'run'])->name('alerts.run');
    Route::get('crm/access-restrictions', [\App\Http\Controllers\AccessRestrictionController::class, 'index'])->name('access-restrictions.index');
    Route::get('crm/customer-credit', [\App\Http\Controllers\CustomerCreditController::class, 'index'])->name('customer-credit.index');
    Route::post('crm/customer-credit', [\App\Http\Controllers\CustomerCreditController::class, 'store'])->name('customer-credit.store');
    Route::post('crm/customer-credit/{creditRequest}/decide', [\App\Http\Controllers\CustomerCreditController::class, 'decide'])->whereNumber('creditRequest')->name('customer-credit.decide');
    Route::get('/crm/tax-report', [\App\Http\Controllers\TaxReportController::class, 'index'])->name('tax-report.index');
    Route::controller(\App\Http\Controllers\ServiceCaseDocsController::class)->group(function () {
        Route::get('/crm/walk-in-repair', 'walkInCreate')->name('service-request.walk-in-create');
        Route::post('/crm/walk-in-repair', 'walkInStore')->name('service-request.walk-in-store');
        Route::post('/crm/service-request/pickups/{pickup}/intake', 'pickupPhotos')->name('service-request.pickup-photos');
        Route::get('/crm/service-request/pickups/{pickup}/slip', 'pickupSlip')->name('service-request.pickup-slip');
        Route::post('/crm/service-request/diagnosis/{diagnosis}/media', 'diagnosisMedia')->name('service-request.diagnosis-media');
        Route::get('/crm/service-request/{id}/otr-report', 'otrReport')->name('service-request.otr-report');
    });
    Route::controller(\App\Http\Controllers\DeliveryAttemptController::class)->group(function () {
        Route::post('/crm/delivery-order/{id}/failed-attempt', 'attempt')->name('delivery.attempt');
        Route::post('/crm/delivery-attempts/{attempt}/review', 'review')->name('delivery.attempt-review');
        Route::get('/crm/delivery-order/{id}/proof', 'proof')->name('delivery.proof');
        Route::get('/crm/failed-deliveries', 'failedReport')->name('delivery.failed-report');
    });
    Route::controller(\App\Http\Controllers\AmcBillingController::class)->group(function () {
        Route::get('/crm/amc-invoices', 'index')->name('amc-invoices.index');
        Route::post('/crm/amc-invoices/generate/{amc}', 'generate')->name('amc-invoices.generate');
        Route::get('/crm/amc-invoices/{id}', 'show')->name('amc-invoices.show');
        Route::get('/crm/amc-reports', 'reports')->name('amc-reports.index');
        Route::post('/crm/amc-devices/{amc}/barcodes', 'deviceBarcode')->name('amcs-request.device-barcode');
        Route::get('/crm/amc-devices/{amc}/labels', 'barcodeLabels')->name('amcs-request.barcode-labels');
    });
    Route::get('/crm/assigned-jobs/{id}/quotation', [\App\Http\Controllers\RemoteQuotationController::class, 'create'])->name('assigned-jobs.quotation-create');
    Route::post('/crm/assigned-jobs/{id}/quotation', [\App\Http\Controllers\RemoteQuotationController::class, 'store'])->name('assigned-jobs.quotation-store');
    Route::get('/crm/assets', [\App\Http\Controllers\AssetController::class, 'index'])->name('assets.index');
    Route::post('/crm/assets', [\App\Http\Controllers\AssetController::class, 'store'])->name('assets.store');
    Route::put('/crm/assets/{id}', [\App\Http\Controllers\AssetController::class, 'update'])->name('assets.update');
    Route::delete('/crm/assets/{id}', [\App\Http\Controllers\AssetController::class, 'destroy'])->name('assets.destroy');
    Route::controller(\App\Http\Controllers\OpsReportController::class)->group(function () {
        Route::get('/crm/handovers', 'handovers')->name('handovers.index');
        Route::post('/crm/handovers', 'storeHandover')->name('handovers.store');
        Route::put('/crm/handovers/{id}', 'updateHandover')->name('handovers.update');
        Route::get('/crm/rating-report', 'ratingReport')->name('rating-report.index');
        Route::get('/crm/penalties', 'penalties')->name('penalties.index');
        Route::post('/crm/penalties', 'storePenalty')->name('penalties.store');
        Route::post('/crm/penalties/{id}/waive', 'waivePenalty')->name('penalties.waive');
    });
    // ROUND5-ROUTES
});
