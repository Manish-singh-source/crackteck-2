<?php

namespace App\Services;

use App\Models\Quotation;
use App\Models\QuotationInvoice;
use App\Models\SalesCommission;
use App\Models\SalesCommissionPayout;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales commission.
 *
 * A closed sale is a quotation the customer accepted (or that was converted). The salesperson on the
 * quotation earns their rate (staff.commission_percent, else the default) on the deal value before tax.
 * The commission is earned as the customer pays the invoice: half the invoice paid = half the commission
 * earned. Payouts pay what was earned and not yet paid, oldest deals first.
 */
class SalesCommissionService
{
    public function rateFor(?Staff $staff): float
    {
        return $staff && $staff->commission_percent !== null
            ? (float) $staff->commission_percent
            : (float) config('sales_commission.default_percent', 2);
    }

    /** Bring every commission row in line with its quotation and invoice. Returns rows touched. */
    public function sync(): int
    {
        $closed = config('sales_commission.closed_statuses', ['accepted', 'converted']);
        $touched = 0;

        Quotation::with('staff')->whereNotNull('staff_id')->chunkById(200, function ($quotes) use ($closed, &$touched) {
            foreach ($quotes as $quote) {
                $row = SalesCommission::where('quotation_id', $quote->id)->first();

                if (! in_array($quote->status, $closed, true)) {
                    // The sale fell through: cancel what was not paid yet.
                    if ($row && (float) $row->paid_amount <= 0 && $row->status !== 'cancelled') {
                        $row->update(['status' => 'cancelled', 'earned_amount' => 0, 'collected_ratio' => 0]);
                        $touched++;
                    }
                    continue;
                }

                $dealValue = max(0, round((float) $quote->subtotal - (float) $quote->discount_amount, 2));
                // A rate already applied to a deal stays, so later rate changes affect only new deals.
                $rate = $row ? (float) $row->rate : $this->rateFor($quote->staff);
                $commission = round($dealValue * $rate / 100, 2);
                $ratio = $this->collectedRatio($quote);
                $earned = round($commission * $ratio, 2);
                $paid = (float) ($row->paid_amount ?? 0);

                $data = [
                    'staff_id' => $quote->staff_id,
                    'lead_id' => $quote->lead_id,
                    'deal_value' => $dealValue,
                    'rate' => $rate,
                    'commission_amount' => $commission,
                    'collected_ratio' => $ratio,
                    'earned_amount' => max($earned, $paid), // never below what was already paid out
                    'status' => $earned <= 0 ? 'pending' : ($paid > 0 && $paid >= $commission ? 'paid' : 'earned'),
                    'closed_at' => $row->closed_at ?? ($quote->accepted_at ?? $quote->updated_at),
                ];

                if (! $row) {
                    SalesCommission::create($data + ['quotation_id' => $quote->id]);
                    $touched++;
                } else {
                    $row->fill($data);
                    if ($row->isDirty()) {
                        $row->save();
                        $touched++;
                    }
                }
            }
        });

        return $touched;
    }

    /** Share of the quotation's invoice the customer has paid (0..1). */
    public function collectedRatio(Quotation $quote): float
    {
        $invoice = QuotationInvoice::where('quote_id', $quote->id)->latest()->first();
        if (! $invoice) {
            return 0.0;
        }
        $total = (float) ($invoice->grand_total ?: $invoice->total_amount ?: $quote->total_amount);
        if ($invoice->payment_status === 'paid' || $total <= 0) {
            return $invoice->payment_status === 'paid' ? 1.0 : 0.0;
        }

        return round(min(1, max(0, (float) $invoice->paid_amount / $total)), 4);
    }

    /** Pay a salesperson's earned commission (all of it, or a part), oldest deals first. */
    public function payout(Staff $staff, float $amount, string $mode, ?string $reference, ?string $notes, int $paidBy): SalesCommissionPayout
    {
        $rows = SalesCommission::where('staff_id', $staff->id)->where('status', 'earned')->orderBy('closed_at')->orderBy('id')->get();
        $due = round($rows->sum(fn ($r) => $r->dueAmount()), 2);

        if ($due <= 0) {
            throw ValidationException::withMessages(['amount' => 'No earned commission is due to '.$staff->first_name.'.']);
        }
        if ($amount <= 0 || round($amount, 2) > $due) {
            throw ValidationException::withMessages(['amount' => 'Pay between ₹0.01 and the amount due, ₹'.number_format($due, 2).'.']);
        }
        if ($mode !== 'cash' && $mode !== 'salary' && blank($reference)) {
            throw ValidationException::withMessages(['payment_reference' => 'Enter the UTR / transaction reference.']);
        }

        return DB::transaction(function () use ($staff, $amount, $mode, $reference, $notes, $paidBy, $rows) {
            $left = round($amount, 2);
            foreach ($rows as $row) {
                if ($left <= 0) {
                    break;
                }
                $pay = min($left, $row->dueAmount());
                $row->paid_amount = round((float) $row->paid_amount + $pay, 2);
                if ((float) $row->paid_amount >= (float) $row->commission_amount) {
                    $row->status = 'paid';
                }
                $row->save();
                $left = round($left - $pay, 2);
            }

            $payout = SalesCommissionPayout::create([
                'payout_number' => 'COM-'.now()->format('Ym').'-'.str_pad((string) (SalesCommissionPayout::count() + 1), 4, '0', STR_PAD_LEFT),
                'staff_id' => $staff->id,
                'amount' => $amount,
                'payment_mode' => $mode,
                'payment_reference' => $reference,
                'notes' => $notes,
                'paid_by' => $paidBy,
                'paid_at' => now(),
            ]);

            try {
                $staff->notify(new \App\Notifications\CrmActivityNotification([
                    'title' => 'Commission paid',
                    'message' => '₹'.number_format($amount, 2).' commission paid ('.$payout->payout_number.').',
                    'category' => 'commission', 'route_name' => 'sales-commissions.index', 'url' => null,
                    'created_at' => now()->toIso8601String(),
                ]));
            } catch (\Throwable $e) {
                report($e);
            }

            return $payout;
        });
    }
}
