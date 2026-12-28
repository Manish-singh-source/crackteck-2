<?php

namespace App\Services;

use App\Models\Amc;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rows 163 / 193: AMC invoices and AMC renewal invoices, stored in the invoices table (amc_id set).
 * The AMC charge (payment_amount) is GST-inclusive at the plan's tax rate.
 * A device added or a plan upgraded after the first invoice is billed on a further invoice for the difference.
 */
class AmcInvoiceService
{
    /** Invoices of a contract that still count. */
    public static function invoices(int $amcId)
    {
        return DB::table('invoices')->where('amc_id', $amcId)->whereNull('deleted_at')->where('status', '!=', 'cancelled')->orderBy('id');
    }

    /** What is charged on the contract but not on an invoice yet. */
    public static function toInvoice(Amc $amc): float
    {
        $left = round(app(AmcLifecycleService::class)->billed($amc) - (float) self::invoices($amc->id)->sum('total_amount'), 2);

        return $left < 1 ? 0 : $left; // contracts are charged in whole rupees
    }

    public function generate(Amc $amc, ?int $staffId = null): object
    {
        $id = DB::transaction(function () use ($amc) {
            $amc = Amc::with(['amcPlan', 'customer'])->whereKey($amc->id)->lockForUpdate()->firstOrFail();
            if ($amc->status === 'cancelled') {
                throw ValidationException::withMessages(['amc' => 'A cancelled AMC cannot be invoiced.']);
            }
            $charge = round((float) app(AmcLifecycleService::class)->billed($amc), 2);
            if ($charge <= 0) {
                throw ValidationException::withMessages(['amc' => "AMC {$amc->request_id} has no charge to invoice (free plan or amount not set)."]);
            }
            $earlier = self::invoices($amc->id)->get();
            $total = self::toInvoice($amc);
            if ($total <= 0) {
                throw ValidationException::withMessages(['amc' => "AMC {$amc->request_id} already has invoice {$earlier->last()->invoice_number}."]);
            }
            if (! (float) $amc->payment_amount) {
                $amc->update(['payment_amount' => (int) round($charge)]); // older contracts: now it is due in Accounts too
            }

            $rate = (float) ($amc->amcPlan?->tax ?? 0);
            $subtotal = round($total / (1 + $rate / 100), 2);
            $paid = $amc->payment_status === 'paid' ? $total
                : min($total, max(0, round(self::captured($amc->id) - (float) $earlier->sum('paid_amount'), 2)));
            $creditDays = (int) ($amc->customer?->credit_days ?? 0);
            $date = now()->startOfDay();
            $type = $amc->renewed_from_id ? 'amc_renewal' : 'amc';
            $prefix = ($type === 'amc_renewal' ? 'AMR-' : 'AMI-').$date->format('Ym').'-';
            $last = DB::table('invoices')->where('invoice_number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('invoice_number')->value('invoice_number');
            $reference = $amc->request_id; // unique, also among cancelled invoices
            for ($n = 2; DB::table('invoices')->where('invoice_id', $reference)->exists(); $n++) {
                $reference = "{$amc->request_id}-{$n}";
            }
            $start = $amc->contractStart();

            return DB::table('invoices')->insertGetId([
                'amc_id' => $amc->id,
                'customer_id' => $amc->customer_id,
                'invoice_number' => $prefix.str_pad(((int) substr((string) $last, -4)) + 1, 4, '0', STR_PAD_LEFT),
                'invoice_id' => $reference,
                'invoice_type' => $type,
                'invoice_date' => $date->toDateString(),
                'due_date' => $date->copy()->addDays($creditDays ?: 7)->toDateString(),
                'currency' => $amc->payment_currency ?: 'INR',
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'tax_amount' => round($total - $subtotal, 2),
                'total_amount' => $total,
                'paid_amount' => $paid,
                'returned_amount' => 0,
                'status' => self::status($paid, $total),
                'paid_at' => $paid >= $total ? now() : null,
                'notes' => ($amc->amcPlan?->plan_name ?? 'AMC').' – '.($type === 'amc_renewal' ? 'renewal ' : '')
                    .($earlier->isNotEmpty() ? 'additional charges after '.$earlier->last()->invoice_number.', ' : '')
                    .($start ? 'period '.$start->format('d M Y').' to '.($amc->contractEnd()?->format('d M Y') ?? '—') : '').($rate ? " (GST {$rate}% incl.)" : ''),
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return DB::table('invoices')->find($id);
    }

    /** The contract already has an invoice: bill what was added since. Returns the invoice number. */
    public function billAddition(Amc $amc, ?int $staffId = null): ?string
    {
        return self::invoices($amc->id)->exists() && self::toInvoice($amc->refresh()) > 0 ? $this->generate($amc, $staffId)->invoice_number : null;
    }

    /** Payments are received per contract: show them on its invoices, oldest first. */
    public static function syncPaid(int $amcId, bool $mayLower = false): void
    {
        $left = self::captured($amcId);
        foreach (self::invoices($amcId)->get() as $i) {
            $paid = min((float) $i->total_amount, max(0, $left));
            $left = round($left - $paid, 2);
            if (! $mayLower) {
                $paid = max($paid, (float) $i->paid_amount);
            }
            if (round($paid, 2) !== round((float) $i->paid_amount, 2)) {
                DB::table('invoices')->where('id', $i->id)->update(['paid_amount' => $paid, 'status' => self::status($paid, (float) $i->total_amount), 'paid_at' => $paid >= (float) $i->total_amount ? now() : null, 'updated_at' => now()]);
            }
        }
    }

    private static function captured(int $amcId): float
    {
        return round((float) DB::table('remote_amc_payments')->where('amc_id', $amcId)->where('status', 'captured')->sum('amount') / 100, 2);
    }

    private static function status(float $paid, float $total): string
    {
        return $paid >= $total ? 'paid' : ($paid > 0 ? 'partially_paid' : 'sent');
    }
}
