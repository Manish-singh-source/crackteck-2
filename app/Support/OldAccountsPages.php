<?php

namespace App\Support;

use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsLedger;
use Illuminate\Http\Request;

/**
 * The earlier Accounts pages list every branch together. Once the company has more than one branch, only
 * the Super Admin may open them; everyone else is taken to the new screen, which shows their own branch.
 */
class OldAccountsPages
{
    private const NEW_SCREEN = [
        'transactions' => 'reports.index', 'revenue' => 'reports.index', 'financial-reports' => 'reports.index', 'tax-report' => 'reports.index', 'payments' => 'receipts.index', 'cash-received' => 'receipts.index', 'client' => 'receipts.index',
        'withdraw' => 'expenses.index', 'reimbursement' => 'expenses.index', 'expenses' => 'expenses.index', 'sales' => 'invoices.index', 'pay-to-vendors' => 'purchases.index', 'creditors-report' => 'outstanding.index',
    ];

    public static function replacement(string $routeName, Request $request): ?string
    {
        $screen = $routeName === 'invoice.index' ? 'invoices.index' : (self::NEW_SCREEN[explode('.', $routeName)[0]] ?? null);
        if (! $screen || AccountsAccess::isSuper() || AccountsAccess::branches()->count() < 2) {
            return null;
        }
        // Returns, e-mail and printing of one CRM invoice of their own branch stay available.
        $id = $request->route('id');
        if (str_starts_with($routeName, 'sales.') && ctype_digit((string) $id) && app(AccountsLedger::class)->invoices()->has("manual:{$id}")) {
            return null;
        }

        return 'accounts.'.$screen;
    }
}
