<?php

namespace App\Http\Controllers;

use App\Models\CompanyExpense;
use App\Models\RepairEstimate;
use App\Services\CustomerPaymentService;
use App\Services\RevenueService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Financial reports: profit & loss, outstanding / debtors, AMC billing,
 * opening & closing stock value, and company expense entry.
 */
class FinanceReportController extends Controller
{
    public const TABS = [
        'pnl' => 'Profit & Loss',
        'debtors' => 'Outstanding & Debtors',
        'amc' => 'AMC Billing',
        'stock' => 'Stock Value',
        'expenses' => 'Expenses',
    ];

    public function __construct(private RevenueService $revenue, private CustomerPaymentService $payments) {}

    public function index(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        $tab = array_key_exists($request->input('tab'), self::TABS) ? $request->input('tab') : 'pnl';

        $data = [
            'pnl' => $this->profitAndLoss($from, $to),
            'debtors' => $this->debtors(),
            'amc' => $this->amcBilling(),
            'stock' => $this->stockValue($from, $to),
            'expenses' => CompanyExpense::with('creator')->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])->latest('expense_date')->latest('id')->get(),
        ];

        if ($export = $request->input('export')) {
            return $this->csv($export, $data, $from, $to);
        }

        return view('crm.reports.financial', ['from' => $from, 'to' => $to, 'tab' => $tab, 'tabs' => self::TABS] + $data);
    }

    public function storeExpense(Request $request)
    {
        $data = $request->validate([
            'expense_date' => 'required|date|before_or_equal:today',
            'category' => ['required', Rule::in(array_keys(CompanyExpense::CATEGORIES))],
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'payee' => 'nullable|string|max:255',
            'payment_mode' => ['nullable', Rule::in(array_keys(CompanyExpense::MODES))],
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);
        $data['created_by'] = auth('staff_web')->id();
        CompanyExpense::create($data);

        return redirect()->route('financial-reports.index', ['tab' => 'expenses', 'from' => $request->input('from'), 'to' => $request->input('to')])
            ->with('success', 'Expense of ₹'.number_format($data['amount'], 2).' recorded.');
    }

    public function destroyExpense(CompanyExpense $expense)
    {
        $expense->delete();

        return redirect()->route('financial-reports.index', ['tab' => 'expenses'])->with('success', 'Expense deleted.');
    }

    // ------------------------------------------------------------------ P&L

    private function profitAndLoss(Carbon $from, Carbon $to): array
    {
        $receipts = $this->revenue->receipts($from, $to)
            // spare parts paid for by customers on service cases
            ->concat(DB::table('service_request_product_request_parts')->whereNull('deleted_at')->where('payment_status', 'paid')
                ->whereBetween('paid_at', [$from, $to])->selectRaw("'spare_part' as source, paid_amount as amount")->get());
        $income = $receipts->groupBy(fn ($r) => $this->streamLabel($r->source))->map(fn ($g) => round((float) $g->sum('amount'), 2))->sortDesc();

        // Cost of goods: products sold, spare parts issued to cases, parts used in workshop repairs.
        $orderCost = (float) DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->whereNull('o.deleted_at')->whereNotIn('o.status', ['cancelled', 'returned'])
            // matched to the revenue side: count the cost once the order is paid or under way
            ->where(fn ($q) => $q->where('o.status', '!=', 'pending')->orWhereIn('o.payment_status', ['completed', 'paid']))
            ->whereBetween(DB::raw('COALESCE(o.delivered_at, o.confirmed_at, o.created_at)'), [$from, $to])
            ->sum(DB::raw('oi.quantity * COALESCE(p.cost_price, 0)'));
        $spareCost = (float) DB::table('service_request_product_request_parts as rp')->join('products as p', 'p.id', '=', 'rp.part_id')
            ->whereNull('rp.deleted_at')->whereBetween('rp.issued_at', [$from, $to])
            ->sum(DB::raw('rp.requested_quantity * COALESCE(p.cost_price, 0)'));
        $repairCost = RepairEstimate::whereBetween('parts_deducted_at', [$from, $to])->get()
            ->sum(function ($e) {
                $costs = DB::table('products')->whereIn('id', collect($e->partLines())->pluck('product_id')->filter())->pluck('cost_price', 'id');

                return collect($e->partLines())->sum(fn ($l) => (int) $l['quantity'] * (float) ($costs[$l['product_id'] ?? 0] ?? 0));
            });
        $cogs = collect([
            'Products sold (e-commerce orders)' => round($orderCost, 2),
            'Spare parts issued to service cases' => round($spareCost, 2),
            'Parts used in workshop repairs' => round($repairCost, 2),
        ]);

        $scrapLoss = (float) DB::table('scrap_items as si')->leftJoin('products as p', 'p.id', '=', 'si.product_id')->whereNull('si.deleted_at')
            ->whereBetween(DB::raw('COALESCE(si.scrapped_at, si.created_at)'), [$from, $to])
            ->sum(DB::raw('si.quantity_scrapped * COALESCE(p.cost_price, 0)'));
        $staffExpenses = (float) DB::table('staff_wallet')->whereIn('status', ['admin_approved', 'paid'])->whereBetween('created_at', [$from, $to])->sum('amount');
        $company = CompanyExpense::whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->get()->groupBy('category')->map(fn ($g) => (float) $g->sum('amount'));

        // Paid out in the period (same cash basis as income). Expense claims are reimbursed through the
        // staff wallet, not through payout requests, so these do not count the same money twice.
        $payouts = (float) DB::table('withdrawal_requests')->where('status', 'paid')->whereBetween('paid_at', [$from, $to])->sum('amount');
        $commission = (float) DB::table('sales_commission_payouts')->whereBetween('paid_at', [$from, $to])->sum('amount');

        $expenses = collect([
            'Field staff expenses (approved claims)' => round($staffExpenses, 2),
            'Engineer / staff payouts (paid)' => round($payouts, 2),
            'Sales commission (paid)' => round($commission, 2),
            'Damaged / scrapped stock written off' => round($scrapLoss, 2),
        ])
            ->merge($company->mapWithKeys(fn ($v, $k) => [CompanyExpense::CATEGORIES[$k] ?? $k => round($v, 2)]));

        $totalIncome = round($income->sum(), 2);
        $totalCogs = round($cogs->sum(), 2);
        $totalExpenses = round($expenses->sum(), 2);
        $gross = round($totalIncome - $totalCogs, 2);
        $net = round($gross - $totalExpenses, 2);

        return compact('income', 'cogs', 'expenses', 'totalIncome', 'totalCogs', 'totalExpenses', 'gross', 'net', 'payouts', 'commission')
            + ['margin' => $totalIncome > 0 ? round($net / $totalIncome * 100, 1) : null];
    }

    private function streamLabel(?string $source): string
    {
        return match ($source) {
            'service', 'service_request' => 'Service charges & repairs',
            'order', 'ecommerce' => 'E-commerce sales',
            'amc' => 'AMC contracts',
            'quotation_invoice', 'sales_invoice', 'invoice' => 'Sales invoices',
            'cash' => 'Cash on delivery',
            'spare_part' => 'Spare part sales',
            default => ucwords(str_replace('_', ' ', (string) $source)) ?: 'Other income',
        };
    }

    // ------------------------------------------------------------------ outstanding

    private function debtors(): array
    {
        $bills = collect($this->payments->targets())->filter(fn ($t) => (float) ($t['due'] ?? 0) > 0)->values();

        // Bill dates, for ageing.
        $dates = [
            'service' => DB::table('service_request_quotations')->pluck(DB::raw('COALESCE(invoice_date, created_at)'), 'request_id'),
            'order' => DB::table('orders')->pluck('created_at', 'id'),
            'amc' => DB::table('amcs')->pluck('created_at', 'id'),
            'invoice' => DB::table('quotation_invoices')->pluck(DB::raw('COALESCE(invoice_date, created_at)'), 'id'),
        ];
        $bills = $bills->map(function ($b) use ($dates) {
            $date = $dates[$b['type']][$b['id']] ?? null;
            $b['date'] = $date ? Carbon::parse($date) : null;
            $b['age'] = $b['date'] ? (int) $b['date']->diffInDays(now()) : 0;

            return $b;
        });

        $buckets = ['0-30' => [0, 30], '31-60' => [31, 60], '61-90' => [61, 90], '90+' => [91, PHP_INT_MAX]];
        $customers = $bills->groupBy(fn ($b) => $b['customer_id'] ?? 0)->map(function (Collection $g) use ($buckets) {
            $row = ['customer' => $g->first()['customer'] ?? 'Unknown', 'customer_id' => $g->first()['customer_id'] ?? null, 'bills' => $g->count(), 'due' => round($g->sum('due'), 2)];
            foreach ($buckets as $label => [$min, $max]) {
                $row[$label] = round($g->filter(fn ($b) => $b['age'] >= $min && $b['age'] <= $max)->sum('due'), 2);
            }
            $row['oldest'] = $g->max('age');

            return $row;
        })->sortByDesc('due')->values();

        return ['bills' => $bills->sortByDesc('age')->values(), 'customers' => $customers, 'buckets' => array_keys($buckets), 'total' => round($bills->sum('due'), 2)];
    }

    // ------------------------------------------------------------------ AMC

    private function amcBilling(): Collection
    {
        $captured = DB::table('remote_amc_payments')->where('status', 'captured')->groupBy('amc_id')
            ->selectRaw('amc_id, SUM(amount) / 100.0 total, MAX(created_at) last')->get()->keyBy('amc_id');

        return DB::table('amcs as a')->leftJoin('amc_plans as p', 'p.id', '=', 'a.amc_plan_id')->leftJoin('customers as c', 'c.id', '=', 'a.customer_id')
            ->whereNull('a.deleted_at')
            ->select('a.*', 'p.plan_name', 'p.duration', 'p.total_cost', DB::raw("TRIM(CONCAT(COALESCE(c.first_name,''),' ',COALESCE(c.last_name,''))) as customer"))
            ->orderByDesc('a.created_at')->get()
            ->map(function ($a) use ($captured) {
                $billed = (float) ($a->payment_amount ?: $a->total_cost ?: 0);
                $paid = $a->payment_status === 'paid' ? $billed : (float) ($captured[$a->id]->total ?? 0);
                $start = Carbon::parse($a->request_date ?? $a->created_at);
                $months = (int) preg_replace('/\D/', '', (string) $a->duration) ?: 12;
                $end = $start->copy()->addMonths($months);

                return (object) [
                    'id' => $a->id, 'number' => $a->request_id, 'customer' => $a->customer ?: '—', 'plan' => $a->plan_name ?? '—',
                    'status' => $a->status, 'billed' => $billed, 'paid' => min($paid, $billed), 'outstanding' => max(0, round($billed - $paid, 2)),
                    'payment_status' => $a->payment_status ?: ($paid >= $billed && $billed > 0 ? 'paid' : 'unpaid'),
                    'start' => $start, 'end' => $end, 'renewal_due' => $end->isFuture() && $end->diffInDays(now()) <= 30,
                    'expired' => $end->isPast(),
                ];
            });
    }

    // ------------------------------------------------------------------ stock

    private function stockValue(Carbon $from, Carbon $to): array
    {
        $openingDate = DB::table('stock_value_snapshots')->where('snapshot_date', '<', $from->toDateString())->max('snapshot_date');
        $openingApprox = false;
        if (! $openingDate) {
            // No snapshot before the period: use the first one recorded in it.
            $openingDate = DB::table('stock_value_snapshots')->where('snapshot_date', '>=', $from->toDateString())->min('snapshot_date');
            $openingApprox = (bool) $openingDate;
        }

        $live = $to->isToday() || $to->isFuture();
        $closingDate = $live ? null : DB::table('stock_value_snapshots')->where('snapshot_date', '<=', $to->toDateString())->max('snapshot_date');

        $opening = $openingDate ? DB::table('stock_value_snapshots')->where('snapshot_date', $openingDate)->get()->keyBy('product_id') : collect();
        $closing = $live
            ? DB::table('products')->whereNull('deleted_at')->get(['id as product_id', 'stock_quantity as quantity', DB::raw('GREATEST(stock_quantity,0) * cost_price as value')])->keyBy('product_id')
            : ($closingDate ? DB::table('stock_value_snapshots')->where('snapshot_date', $closingDate)->get()->keyBy('product_id') : collect());

        $names = DB::table('products')->pluck('product_name', 'id');
        $rows = $opening->keys()->merge($closing->keys())->unique()->map(fn ($id) => [
            'product' => $names[$id] ?? 'Product #'.$id,
            'opening_qty' => (int) ($opening[$id]->quantity ?? 0),
            'opening_value' => round((float) ($opening[$id]->value ?? 0), 2),
            'closing_qty' => (int) ($closing[$id]->quantity ?? 0),
            'closing_value' => round((float) ($closing[$id]->value ?? 0), 2),
        ])->sortByDesc('closing_value')->values();

        return [
            'rows' => $rows,
            'opening' => round($rows->sum('opening_value'), 2),
            'closing' => round($rows->sum('closing_value'), 2),
            'opening_date' => $openingDate, 'opening_approx' => $openingApprox,
            'closing_label' => $live ? 'live (now)' : ($closingDate ?: 'no snapshot'),
        ];
    }

    // ------------------------------------------------------------------ export

    private function csv(string $tab, array $data, Carbon $from, Carbon $to)
    {
        [$head, $rows] = match ($tab) {
            'debtors' => [['Customer', 'Bills', 'Outstanding', '0-30', '31-60', '61-90', '90+', 'Oldest (days)'],
                $data['debtors']['customers']->map(fn ($r) => [$r['customer'], $r['bills'], $r['due'], $r['0-30'], $r['31-60'], $r['61-90'], $r['90+'], $r['oldest']])],
            'amc' => [['AMC', 'Customer', 'Plan', 'Status', 'Billed', 'Paid', 'Outstanding', 'Start', 'End'],
                $data['amc']->map(fn ($a) => [$a->number, $a->customer, $a->plan, $a->status, $a->billed, $a->paid, $a->outstanding, $a->start->toDateString(), $a->end->toDateString()])],
            'stock' => [['Product', 'Opening qty', 'Opening value', 'Closing qty', 'Closing value'],
                $data['stock']['rows']->map(fn ($r) => array_values($r))],
            'expenses' => [['Date', 'Category', 'Amount', 'Payee', 'Mode', 'Reference', 'Notes'],
                $data['expenses']->map(fn ($e) => [$e->expense_date->toDateString(), CompanyExpense::CATEGORIES[$e->category] ?? $e->category, $e->amount, $e->payee, $e->payment_mode, $e->reference, $e->notes])],
            default => [['Section', 'Line', 'Amount'], collect()
                ->merge($data['pnl']['income']->map(fn ($v, $k) => ['Income', $k, $v])->values())
                ->push(['Income', 'Total income', $data['pnl']['totalIncome']])
                ->merge($data['pnl']['cogs']->map(fn ($v, $k) => ['Cost of goods', $k, $v])->values())
                ->push(['Gross profit', '', $data['pnl']['gross']])
                ->merge($data['pnl']['expenses']->map(fn ($v, $k) => ['Expenses', $k, $v])->values())
                ->push(['Net profit', '', $data['pnl']['net']])],
        };

        $name = $tab.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
