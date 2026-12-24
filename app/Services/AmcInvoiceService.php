<?php

namespace App\Services;

use App\Models\Amc;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rows 163 / 193: AMC invoices and AMC renewal invoices, stored in the invoices table (amc_id set).
 * The AMC charge (payment_amount) is GST-inclusive at the plan's tax rate.
 */
class AmcInvoiceService
{
    public function generate(Amc $amc, ?int $staffId = null): object
    {
        $amc->loadMissing(['amcPlan', 'customer']);
        $existing = DB::table('invoices')->where('amc_id', $amc->id)->whereNull('deleted_at')->where('status', '!=', 'cancelled')->first();
        if ($existing) {
            throw ValidationException::withMessages(['amc' => "AMC {$amc->request_id} already has invoice {$existing->invoice_number}."]);
        }
        if ($amc->status === 'cancelled') {
            throw ValidationException::withMessages(['amc' => 'A cancelled AMC cannot be invoiced.']);
        }

        $total = round((float) app(AmcLifecycleService::class)->billed($amc), 2);
        if ($total <= 0) {
            throw ValidationException::withMessages(['amc' => "AMC {$amc->request_id} has no charge to invoice (free plan or amount not set)."]);
        }
        $rate = (float) ($amc->amcPlan?->tax ?? 0);
        $subtotal = round($total / (1 + $rate / 100), 2);
        $paid = $amc->payment_status === 'paid' ? $total
            : round((float) DB::table('remote_amc_payments')->where('amc_id', $amc->id)->where('status', 'captured')->sum('amount') / 100, 2);
        $creditDays = (int) ($amc->customer?->credit_days ?? 0);
        $date = now()->startOfDay();
        $type = $amc->renewed_from_id ? 'amc_renewal' : 'amc';

        $id = DB::transaction(function () use ($amc, $total, $subtotal, $paid, $creditDays, $date, $type, $rate) {
            $prefix = ($type === 'amc_renewal' ? 'AMR-' : 'AMI-').$date->format('Ym').'-';
            $last = DB::table('invoices')->where('invoice_number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('invoice_number')->value('invoice_number');
            $number = $prefix.str_pad(((int) substr((string) $last, -4)) + 1, 4, '0', STR_PAD_LEFT);
            $start = $amc->contractStart();
            $end = $amc->contractEnd();

            return DB::table('invoices')->insertGetId([
                'amc_id' => $amc->id,
                'customer_id' => $amc->customer_id,
                'invoice_number' => $number,
                'invoice_id' => $amc->request_id,
                'invoice_type' => $type,
                'invoice_date' => $date->toDateString(),
                'due_date' => $date->copy()->addDays($creditDays ?: 7)->toDateString(),
                'currency' => $amc->payment_currency ?: 'INR',
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'tax_amount' => round($total - $subtotal, 2),
                'total_amount' => $total,
                'paid_amount' => min($paid, $total),
                'returned_amount' => 0,
                'status' => $paid >= $total ? 'paid' : ($paid > 0 ? 'partially_paid' : 'sent'),
                'paid_at' => $paid >= $total ? now() : null,
                'notes' => ($amc->amcPlan?->plan_name ?? 'AMC').' – '.($type === 'amc_renewal' ? 'renewal ' : '')
                    .($start ? 'period '.$start->format('d M Y').' to '.($end?->format('d M Y') ?? '—') : '').($rate ? " (GST {$rate}% incl.)" : ''),
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return DB::table('invoices')->find($id);
    }
}
