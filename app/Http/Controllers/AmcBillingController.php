<?php

namespace App\Http\Controllers;

use App\Models\Amc;
use App\Models\AmcProduct;
use App\Services\AmcInvoiceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Milon\Barcode\Facades\DNS1DFacade;

/**
 * Round 5: row 155 AMC device barcodes, rows 163 / 193 AMC (renewal) invoices,
 * rows 228 / 229 AMC report and AMC renewal report.
 */
class AmcBillingController extends Controller
{
    /* ------------------------------------------------------------- invoices (163 / 193) */

    public function index(Request $request)
    {
        $type = $request->input('type');
        $invoices = DB::table('invoices as i')->join('amcs as a', 'a.id', '=', 'i.amc_id')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->whereNull('i.deleted_at')->whereNotNull('i.amc_id')
            ->when($type, fn ($q) => $q->where('i.invoice_type', $type))
            ->when($request->input('state') === 'unpaid', fn ($q) => $q->whereColumn('i.paid_amount', '<', 'i.total_amount')->where('i.status', '!=', 'cancelled'))
            ->orderByDesc('i.invoice_date')->orderByDesc('i.id')
            ->get(['i.*', 'a.request_id as amc_ref', 'a.amc_type', 'c.first_name', 'c.last_name']);

        // AMCs with a charge that is not (fully) invoiced yet
        $invoiced = DB::table('invoices')->whereNotNull('amc_id')->whereNull('deleted_at')->where('status', '!=', 'cancelled')->groupBy('amc_id')->selectRaw('amc_id, SUM(total_amount) total')->pluck('total', 'amc_id');
        $toBill = Amc::with(['customer', 'amcPlan'])->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->orderByDesc('id')->get()
            ->each(fn ($a) => $a->to_invoice = round(app(\App\Services\AmcLifecycleService::class)->billed($a) - (float) ($invoiced[$a->id] ?? 0), 2))->filter(fn ($a) => $a->to_invoice >= 1);

        $stats = [
            'count' => $invoices->count(),
            'billed' => $invoices->where('status', '!=', 'cancelled')->sum('total_amount'),
            'collected' => $invoices->where('status', '!=', 'cancelled')->sum('paid_amount'),
            'overdue' => $invoices->filter(fn ($i) => $i->status !== 'cancelled' && $i->paid_amount < $i->total_amount && $i->due_date && Carbon::parse($i->due_date)->lt(today()))->sum(fn ($i) => $i->total_amount - $i->paid_amount),
        ];

        return view('crm.amc-billing.invoices', compact('invoices', 'toBill', 'stats', 'type'));
    }

    public function generate(Request $request, $amcId)
    {
        $amc = Amc::with(['amcPlan', 'customer'])->findOrFail($amcId);
        try {
            $invoice = app(AmcInvoiceService::class)->generate($amc, auth('staff_web')->id());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('amc-invoices.show', $invoice->id)->with('success', "Invoice {$invoice->invoice_number} raised for {$amc->request_id}.");
    }

    public function show($id)
    {
        $invoice = DB::table('invoices')->whereNotNull('amc_id')->whereNull('deleted_at')->where('id', $id)->first();
        abort_unless($invoice, 404);
        $amc = Amc::with(['customer', 'amcPlan', 'amcProducts', 'customerAddress'])->findOrFail($invoice->amc_id);

        return view('crm.amc-billing.invoice', compact('invoice', 'amc'));
    }

    /* --------------------------------------------------------------------- reports (228 / 229) */

    public function reports(Request $request)
    {
        $tab = $request->input('tab') === 'renewals' ? 'renewals' : 'amc';
        $window = max(7, min(180, (int) $request->input('days', 60)));
        $svc = app(\App\Services\AmcLifecycleService::class);

        $amcs = Amc::with(['customer', 'amcPlan'])->whereNull('deleted_at')->withCount('amcProducts')->get()
            ->each(function ($a) use ($svc) {
                $a->value = $svc->billed($a);
                $a->end = $a->contractEnd();
                $a->days_left = $a->end ? (int) today()->diffInDays($a->end, false) : null;
            });
        $ids = $amcs->pluck('id');
        $visits = DB::table('amc_schedule_meetings')->whereIn('amc_id', $ids)->select('amc_id', 'status', DB::raw('COUNT(*) n'))->groupBy('amc_id', 'status')->get()->groupBy('amc_id');
        $tickets = DB::table('amc_tickets')->whereIn('amc_id', $ids)->select('amc_id', 'status', DB::raw('COUNT(*) n'))->groupBy('amc_id', 'status')->get()->groupBy('amc_id');
        $invoiced = DB::table('invoices')->whereIn('amc_id', $ids)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->select('amc_id', DB::raw('SUM(total_amount) billed'), DB::raw('SUM(paid_amount) paid'))->groupBy('amc_id')->get()->keyBy('amc_id');
        $amcs->each(function ($a) use ($visits, $tickets, $invoiced) {
            $v = $visits->get($a->id, collect());
            $a->visits_done = (int) $v->where('status', 'completed')->sum('n');
            $a->visits_total = (int) $v->sum('n');
            $a->visits_missed = (int) $v->where('status', 'missed')->sum('n')
                + (int) DB::table('amc_schedule_meetings')->where('amc_id', $a->id)->where('status', 'scheduled')->where('scheduled_at', '<', now()->startOfDay())->count();
            $t = $tickets->get($a->id, collect());
            $a->tickets_open = (int) $t->where('status', '!=', 'resolved')->sum('n');
            $a->tickets_total = (int) $t->sum('n');
            $a->billed = (float) ($invoiced[$a->id]->billed ?? 0);
            $a->paid = (float) ($invoiced[$a->id]->paid ?? 0);
        });

        $active = $amcs->where('status', 'active');
        $summary = [
            'active' => $active->count(),
            'devices' => $active->sum('amc_products_count'),
            'value' => $active->sum('value'),
            'billed' => $amcs->sum('billed'),
            'paid' => $amcs->sum('paid'),
            'visits_done' => $active->sum('visits_done'),
            'visits_total' => $active->sum('visits_total'),
            'visits_missed' => $active->sum('visits_missed'),
            'tickets_open' => $active->sum('tickets_open'),
        ];
        $byPlan = $active->groupBy(fn ($a) => $a->amcPlan?->plan_name ?? 'No plan')->map(fn ($g) => ['count' => $g->count(), 'value' => $g->sum('value'), 'devices' => $g->sum('amc_products_count')]);
        $byType = $active->groupBy(fn ($a) => ucfirst($a->amc_type ?: 'n/a'))->map->count();

        // Renewal report
        $base = $amcs->where('status', 'active')->filter(fn ($a) => $a->end !== null);
        $due = $base->whereNull('renewed_to_id')->filter(fn ($a) => $a->days_left >= 0 && $a->days_left <= $window)->sortBy('days_left');
        $expired = $base->whereNull('renewed_to_id')->filter(fn ($a) => $a->days_left < 0)->sortBy('days_left');
        $renewed = $amcs->whereNotNull('renewed_to_id')->map(function ($a) use ($amcs) {
            $a->renewal = $amcs->firstWhere('id', $a->renewed_to_id);

            return $a;
        });
        $endedTotal = $renewed->count() + $expired->count();
        $renewalRate = $endedTotal ? round($renewed->count() * 100 / $endedTotal, 1) : null;

        if ($request->input('export') === 'csv') {
            return $this->csv($tab, $tab === 'amc' ? $amcs : $due->concat($expired));
        }

        return view('crm.amc-billing.reports', compact('tab', 'window', 'amcs', 'summary', 'byPlan', 'byType', 'due', 'expired', 'renewed', 'renewalRate'));
    }

    private function csv(string $tab, $rows)
    {
        return response()->streamDownload(function () use ($tab, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $tab === 'amc'
                ? ['AMC', 'Customer', 'Plan', 'Type', 'Status', 'Start', 'End', 'Devices', 'Value', 'Invoiced', 'Paid', 'Visits done', 'Visits planned', 'Visits missed', 'Open tickets']
                : ['AMC', 'Customer', 'Phone', 'Plan', 'Ends', 'Days left', 'Value']);
            foreach ($rows as $a) {
                $name = trim(($a->customer->first_name ?? '').' '.($a->customer->last_name ?? ''));
                fputcsv($out, $tab === 'amc'
                    ? [$a->request_id, $name, $a->amcPlan?->plan_name, $a->amc_type, $a->status, $a->contractStart()?->toDateString(), $a->end?->toDateString(), $a->amc_products_count, $a->value, $a->billed, $a->paid, $a->visits_done, $a->visits_total, $a->visits_missed, $a->tickets_open]
                    : [$a->request_id, $name, $a->customer->phone ?? '', $a->amcPlan?->plan_name, $a->end?->toDateString(), $a->days_left, $a->value]);
            }
            fclose($out);
        }, "amc-{$tab}-report.csv", ['Content-Type' => 'text/csv']);
    }

    /* ---------------------------------------------------------------- device barcodes (155) */

    public function deviceBarcode(Request $request, $amcId)
    {
        $amc = Amc::with('amcProducts')->findOrFail($amcId);
        $made = 0;
        foreach ($amc->amcProducts as $device) {
            if ($device->barcode && ! $request->boolean('regenerate')) {
                continue;
            }
            do {
                $code = 'AMC'.str_pad((string) $amc->id, 4, '0', STR_PAD_LEFT).'D'.str_pad((string) $device->id, 5, '0', STR_PAD_LEFT).strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
            } while (AmcProduct::where('barcode', $code)->exists());
            $device->update(['barcode' => $code]);
            $made++;
        }

        return back()->with('success', $made ? "Barcode assigned to {$made} device(s). Print the labels and stick them on the devices." : 'Every device already has a barcode.');
    }

    public function barcodeLabels($amcId)
    {
        $amc = Amc::with(['amcProducts', 'customer', 'amcPlan'])->findOrFail($amcId);
        $labels = $amc->amcProducts->filter(fn ($d) => $d->barcode)->map(fn ($d) => [
            'device' => $d,
            'svg' => DNS1DFacade::getBarcodeSVG($d->barcode, 'C128', 1.4, 48, 'black', false),
        ]);

        return view('crm.amc-billing.labels', compact('amc', 'labels'));
    }
}
