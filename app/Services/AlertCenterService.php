<?php

namespace App\Services;

use App\Models\Amc;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rows 8-11, 161: the alerts the business acts on.
 *   stock_ageing : units in stock longer than 90 days (warning) / 180 days (critical)
 *   warranty     : product warranties (sold units) and audited customer devices expiring within 30 days
 *   creditor     : vendor bills with money due in the next 7 days or overdue
 *   amc_renewal  : AMCs whose contract ends within 30 days, or ended and not renewed
 *
 * Each alert: key (stable, used to avoid repeats), title, message, severity, date, link.
 */
class AlertCenterService
{
    public const TYPES = [
        'stock_ageing' => ['Stock ageing', 'mdi-timer-sand', 'warehouse.low-stock.index'],
        'warranty' => ['Warranty expiry', 'mdi-shield-alert', 'alerts.index'],
        'creditor' => ['Creditor payments due', 'mdi-cash-clock', 'creditors-report.index'],
        'amc_renewal' => ['AMC renewals', 'mdi-autorenew', 'amcs-lists.index'],
    ];

    public const AGEING_WARN_DAYS = 90;

    public const AGEING_CRITICAL_DAYS = 180;

    public const WARRANTY_DAYS = 30;

    public const CREDITOR_DAYS = 7;

    public const AMC_DAYS = 30;

    /** @return array<string, Collection> */
    public function all(): array
    {
        return [
            'stock_ageing' => $this->stockAgeing(),
            'warranty' => $this->warranties(),
            'creditor' => $this->creditors(),
            'amc_renewal' => $this->amcRenewals(),
        ];
    }

    public function stockAgeing(): Collection
    {
        return DB::table('product_serials as s')->join('products as p', 'p.id', '=', 's.product_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')
            ->whereNull('s.deleted_at')->whereNull('p.deleted_at')->where('s.status', 'active')
            ->where('s.created_at', '<=', now()->subDays(self::AGEING_WARN_DAYS))
            ->selectRaw('p.id, p.product_name, p.sku, w.name as warehouse, COUNT(*) units, MIN(s.created_at) oldest, SUM(COALESCE(NULLIF(s.cost_price,0), p.cost_price, 0)) value')
            ->groupBy('p.id', 'p.product_name', 'p.sku', 'w.name')->orderBy('oldest')->get()
            ->map(function ($r) {
                $days = (int) Carbon::parse($r->oldest)->diffInDays(now());
                $critical = $days > self::AGEING_CRITICAL_DAYS;

                return [
                    'key' => 'stock_ageing:'.$r->id.':'.($r->warehouse ?? '-').':'.($critical ? 'critical' : 'warn'),
                    'title' => $r->product_name,
                    'message' => "{$r->units} unit(s) in ".($r->warehouse ?? 'stock')." for over ".($critical ? self::AGEING_CRITICAL_DAYS : self::AGEING_WARN_DAYS)." days (oldest {$days} days, ₹".number_format((float) $r->value, 2).' at cost).',
                    'severity' => $critical ? 'danger' : 'warning',
                    'date' => Carbon::parse($r->oldest),
                    'days' => $days,
                    'url' => route('operations-reports.index', ['tab' => 'ageing']),
                ];
            });
    }

    public function warranties(): Collection
    {
        $until = today()->addDays(self::WARRANTY_DAYS);
        $sold = DB::table('warranties as w')->leftJoin('products as p', 'p.id', '=', 'w.product_id')->whereNull('w.deleted_at')
            ->whereBetween('w.end_date', [today()->toDateString(), $until->toDateString()])
            ->get(['w.id', 'w.warranty_number', 'w.serial_number', 'w.customer_name', 'w.customer_phone', 'w.end_date', 'p.product_name'])
            ->map(fn ($w) => $this->warrantyAlert('warranty:'.$w->id, ($w->product_name ?? 'Product').' · '.$w->serial_number,
                "Warranty {$w->warranty_number} of {$w->customer_name} ({$w->customer_phone})", $w->end_date, route('warranty-master.show', $w->id)));

        $devices = DB::table('audit_devices')->where('warranty_status', 'in_warranty')
            ->whereBetween('warranty_expiry_date', [today()->toDateString(), $until->toDateString()])
            ->get(['id', 'brand', 'model', 'serial_number', 'warranty_expiry_date'])
            ->map(fn ($d) => $this->warrantyAlert('warranty:audit:'.$d->id, trim("{$d->brand} {$d->model}").' · '.$d->serial_number,
                'Customer device (audit): manufacturer warranty ends', $d->warranty_expiry_date, route('audit.index')));

        return $sold->concat($devices)->sortBy('days')->values();
    }

    public function creditors(): Collection
    {
        return DB::table('vendor_purchase_orders as b')->leftJoin('vendors as v', 'v.id', '=', 'b.vendor_id')
            ->whereNull('b.deleted_at')->whereNotIn('b.po_status', ['rejected', 'cancelled'])
            ->where('b.po_amount_pending', '>', 0)->whereNotNull('b.po_amount_due_date')
            ->whereDate('b.po_amount_due_date', '<=', today()->addDays(self::CREDITOR_DAYS))
            ->orderBy('b.po_amount_due_date')
            ->get(['b.id', 'b.invoice_number', 'b.po_number', 'b.po_amount_pending', 'b.po_amount_due_date', 'v.company_name', 'v.first_name'])
            ->map(function ($b) {
                $days = (int) today()->diffInDays(Carbon::parse($b->po_amount_due_date), false);
                $overdue = $days < 0;

                return [
                    'key' => 'creditor:'.$b->id.':'.($overdue ? 'overdue' : 'due'),
                    'title' => ($b->company_name ?: $b->first_name ?: 'Vendor').' · bill '.($b->invoice_number ?: $b->po_number),
                    'message' => '₹'.number_format((float) $b->po_amount_pending, 2).($overdue ? ' overdue by '.abs($days).' day(s).' : ($days === 0 ? ' due today.' : " due in {$days} day(s)."))
                        .' Due date '.Carbon::parse($b->po_amount_due_date)->format('d M Y').'.',
                    'severity' => $overdue ? 'danger' : 'warning',
                    'date' => Carbon::parse($b->po_amount_due_date),
                    'days' => $days,
                    'url' => route('creditors-report.index'),
                ];
            });
    }

    public function amcRenewals(): Collection
    {
        return Amc::with(['customer', 'amcPlan'])->where('status', 'active')->whereNull('renewed_to_id')->get()
            ->map(function (Amc $amc) {
                $days = $amc->daysToRenewal();
                if ($days === null || $days > self::AMC_DAYS) {
                    return null;
                }
                $expired = $days < 0;

                return [
                    'key' => 'amc_renewal:'.$amc->id.':'.($expired ? 'expired' : 'due'),
                    'title' => $amc->request_id.' · '.trim(($amc->customer?->first_name ?? '').' '.($amc->customer?->last_name ?? '')),
                    'message' => ($amc->amcPlan?->plan_name ?? 'AMC').($expired ? ' ended '.abs($days).' day(s) ago and is not renewed.' : ' ends in '.$days.' day(s) on '.$amc->contractEnd()->format('d M Y').'. Renew it.'),
                    'severity' => $expired ? 'danger' : ($days <= 7 ? 'danger' : 'warning'),
                    'date' => $amc->contractEnd(),
                    'days' => $days,
                    'url' => route('amcs-request.view', $amc->id),
                ];
            })->filter()->sortBy('days')->values();
    }

    /**
     * Send bell + push alerts that were not sent before. Returns the number sent per type.
     *
     * @return array<string,int>
     */
    public function sendNew(): array
    {
        $sent = [];
        foreach ($this->all() as $type => $alerts) {
            $sent[$type] = 0;
            $known = DB::table('alert_logs')->whereIn('alert_key', $alerts->pluck('key'))->pluck('alert_key')->flip();
            foreach ($alerts as $a) {
                if (isset($known[$a['key']])) {
                    continue;
                }
                StaffAlert::send(self::TYPES[$type][0].': '.$a['title'], $a['message'], 'alert_'.$type, 'alerts.index', ['type' => $type], null, $a['severity'] === 'danger');
                DB::table('alert_logs')->insert([
                    'alert_type' => $type, 'alert_key' => $a['key'], 'message' => mb_substr($a['message'], 0, 500),
                    'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $sent[$type]++;
            }
        }

        return $sent;
    }

    private function warrantyAlert(string $key, string $title, string $what, $end, string $url): array
    {
        $end = Carbon::parse($end);
        $days = (int) today()->diffInDays($end, false);

        return [
            'key' => $key.':'.($days <= 7 ? '7d' : '30d'),
            'title' => $title,
            'message' => "{$what} on {$end->format('d M Y')} ({$days} day(s) left).",
            'severity' => $days <= 7 ? 'danger' : 'warning',
            'date' => $end,
            'days' => $days,
            'url' => $url,
        ];
    }
}
