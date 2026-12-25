<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Models\VendorPurchaseOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Creditors = vendors we still owe money to, built from the vendor purchase bills
 * (Accounts > Payments to Vendors). A bill counts while it has a pending amount
 * and is not rejected or cancelled.
 */
class CreditorsReportController extends Controller
{
    private const AGING = [
        'current' => 'Not yet due',
        '1_30' => '1–30 days overdue',
        '31_60' => '31–60 days overdue',
        '61_90' => '61–90 days overdue',
        '90_plus' => '90+ days overdue',
    ];

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $query = VendorPurchaseOrder::with('vendor')
            ->where('po_amount_pending', '>', 0)
            ->whereNotIn('po_status', ['rejected', 'cancelled']);

        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->query('vendor_id'));
        }
        if ($request->filled('from')) {
            $query->whereDate('purchase_date', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('purchase_date', '<=', $request->query('to'));
        }

        $today = today();
        $bills = $query->orderBy('po_amount_due_date')->get()->map(function (VendorPurchaseOrder $bill) use ($today) {
            $due = $bill->po_amount_due_date ? Carbon::parse($bill->po_amount_due_date)->startOfDay() : null;
            $overdueDays = ($due && $due->lt($today)) ? (int) $due->diffInDays($today) : 0;
            $bill->overdue_days = $overdueDays;
            $bill->aging = match (true) {
                $overdueDays === 0 => 'current',
                $overdueDays <= 30 => '1_30',
                $overdueDays <= 60 => '31_60',
                $overdueDays <= 90 => '61_90',
                default => '90_plus',
            };

            return $bill;
        });

        $aging = $request->query('aging');
        if ($aging === 'overdue') {
            $bills = $bills->where('overdue_days', '>', 0)->values();
        } elseif (array_key_exists((string) $aging, self::AGING)) {
            $bills = $bills->where('aging', $aging)->values();
        }

        $summary = [
            'payable' => $bills->sum('po_amount_pending'),
            'overdue' => $bills->where('overdue_days', '>', 0)->sum('po_amount_pending'),
            'bills' => $bills->count(),
            'vendors' => $bills->pluck('vendor_id')->unique()->count(),
        ];

        $agingTotals = collect(self::AGING)->map(fn ($label, $key) => [
            'label' => $label,
            'amount' => $bills->where('aging', $key)->sum('po_amount_pending'),
            'count' => $bills->where('aging', $key)->count(),
        ]);

        $byVendor = $bills->groupBy('vendor_id')->map(fn ($vendorBills) => [
            'vendor' => $vendorBills->first()->vendor,
            'bills' => $vendorBills->count(),
            'billed' => $vendorBills->sum('po_amount'),
            'paid' => $vendorBills->sum('po_amount_paid'),
            'pending' => $vendorBills->sum('po_amount_pending'),
            'overdue' => $vendorBills->where('overdue_days', '>', 0)->sum('po_amount_pending'),
            'oldest_due' => $vendorBills->min('po_amount_due_date'),
        ])->sortByDesc('pending')->values();

        $vendors = Vendor::orderBy('first_name')->get(['id', 'first_name', 'last_name', 'company_name']);
        $agingLabels = self::AGING;

        return view('/crm/accounts/creditors-report/index', compact('bills', 'summary', 'agingTotals', 'byVendor', 'vendors', 'agingLabels'));
    }
}
