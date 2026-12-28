<?php

namespace App\Services\Warehouse;

use App\Jobs\SendFcmNotification;
use App\Models\AccountRecord;
use App\Models\Invoice;
use App\Models\ProductSerial;
use App\Models\StockDelivery;
use App\Models\StockDeliveryItem;
use App\Services\Accounts\AccountsEntry;
use App\Services\Accounts\AccountsLedger;
use App\Services\BranchStockService;
use App\Services\WarrantyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivery of a sales invoice. Assigned -> every unit scanned and dispatched (stock goes down) -> scanned again at the
 * customer, OTP and payment checked -> delivered (warranty starts). Or brought back undelivered (stock goes up again).
 */
class Deliveries
{
    /** What the customer still owes on the invoice. */
    public static function balance(Invoice $invoice): float
    {
        return (float) (app(AccountsLedger::class)->invoice('manual:'.$invoice->id)['balance'] ?? 0);
    }

    public static function addressOf(Invoice $invoice): ?string
    {
        $typed = AccountRecord::for('manual', $invoice->id)->data['billing_address'] ?? null;
        $a = $typed ? null : \App\Models\CustomerAddressDetail::where('customer_id', $invoice->customer_id)->orderByDesc('is_primary')->first();

        return $typed ?: ($a ? implode(', ', array_filter([$a->address1, $a->address2, $a->city, $a->state, $a->pincode])) : null);
    }

    public function assign(Invoice $invoice, array $d): StockDelivery
    {
        $delivery = DB::transaction(function () use ($invoice, $d) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->fulfilment !== 'reserved' || $invoice->status === 'cancelled') {
                $this->fail("Invoice {$invoice->invoice_number} has no goods waiting for dispatch.");
            }
            if ($invoice->deliveries()->whereIn('status', ['assigned', 'dispatched'])->exists()) {
                $this->fail("Invoice {$invoice->invoice_number} already has an open delivery.");
            }
            $delivery = StockDelivery::create($d + ['delivery_number' => DocNumber::next('stock_deliveries', 'delivery_number', 'DLV'), 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'assigned_by' => auth('staff_web')->id()]);
            foreach ($invoice->items()->whereNotNull('product_id')->get() as $item) {
                $delivery->items()->create(['invoice_item_id' => $item->id, 'product_id' => $item->product_id, 'warehouse_id' => $item->warehouse_id, 'quantity' => $item->quantity, 'serial_ids' => InvoiceStock::serialIds($item) ?: null]);
            }

            return $delivery;
        });
        if ($delivery->delivery_person_id) {
            SendFcmNotification::dispatch([$delivery->delivery_person_id], 'New delivery', "{$delivery->delivery_number} for invoice {$invoice->invoice_number}.", ['category' => 'stock_delivery', 'delivery_id' => (string) $delivery->id], []);
        }

        return $delivery;
    }

    /**
     * Check one scanned number against the units allocated to the invoice, and remember it.
     *
     * @return array{item:StockDeliveryItem,serial:ProductSerial}
     */
    public function scan(StockDelivery $delivery, string $code): array
    {
        return DB::transaction(function () use ($delivery, $code) {
            $delivery = $this->lock($delivery, ['assigned', 'dispatched']);
            $column = $delivery->status === 'assigned' ? 'dispatch_scans' : 'delivery_scans';
            $serial = ProductSerial::with('product')->code(trim($code))->first();
            if (! $serial) {
                $this->fail("{$code} is not a known serial number.");
            }
            $item = $delivery->items->first(fn ($i) => in_array($serial->id, $i->serial_ids ?? [], true));
            if (! $item) {
                $other = InvoiceStock::saleOf($serial)['invoice'];
                $this->fail(match (true) {
                    in_array($serial->status, ['dispatched', 'delivered', 'installed', 'sold'], true) => "{$serial->final_serial} was already dispatched".($other ? " on invoice {$other->invoice_number}" : '').'.',
                    $other && $serial->status === 'reserved' => "Wrong unit: {$serial->final_serial} is reserved for invoice {$other->invoice_number}.",
                    default => "Wrong unit: {$serial->final_serial} is not allocated to this invoice.",
                });
            }
            $scans = $item->{$column} ?? [];
            if (in_array($serial->id, $scans, true)) {
                $this->fail("{$serial->final_serial} is already scanned.");
            }
            $item->update([$column => [...$scans, $serial->id]]);

            return ['item' => $item, 'serial' => $serial];
        });
    }

    /** Units that still have to be scanned in the current step. */
    public static function missing(StockDelivery $delivery): int
    {
        $column = $delivery->status === 'assigned' ? 'dispatch_scans' : 'delivery_scans';

        return $delivery->items->sum(fn ($i) => count(array_diff($i->serial_ids ?? [], $i->{$column} ?? [])));
    }

    public function dispatch(StockDelivery $delivery): StockDelivery
    {
        return DB::transaction(function () use ($delivery) {
            $delivery = $this->lock($delivery, ['assigned']);
            $this->scanned($delivery);
            // Marked first: from here the goods no longer count as reserved, so the stock below is theirs to take.
            $delivery->invoice->update(['fulfilment' => 'dispatched']);
            foreach ($delivery->items as $item) {
                $units = ProductSerial::whereIn('id', $item->serial_ids ?? [])->lockForUpdate()->get();
                if ($units->contains(fn ($s) => $s->status !== 'reserved')) {
                    $this->fail('A unit of this delivery is no longer reserved for the invoice.');
                }
                BranchStockService::change($item->product_id, $item->warehouse_id, -$item->quantity, 'sale', $delivery, "Dispatched on {$delivery->delivery_number}, invoice {$delivery->invoice->invoice_number}");
                $units->each(fn ($s) => $s->update(['status' => 'dispatched', 'warehouse_id' => null]));
            }
            $delivery->update(['status' => 'dispatched', 'dispatched_at' => now(), 'dispatched_by' => $this->staffId()]);

            return $delivery;
        });
    }

    public function sendOtp(StockDelivery $delivery): bool
    {
        if ($delivery->status !== 'dispatched') {
            $this->fail('The goods are not out for delivery.');
        }
        $this->scanned($delivery);

        return Otp::sms($delivery->customer?->phone, Otp::issue($delivery));
    }

    /**
     * Hand over to the customer. $d: otp, received_by_name, photos, payment_mode, payment_reference, note. $withoutOtp: office only, needs a note.
     */
    public function complete(StockDelivery $delivery, array $d, bool $withoutOtp = false): StockDelivery
    {
        $delivery->refresh();
        if ($delivery->status !== 'dispatched') {
            $this->fail("{$delivery->delivery_number} is ".mb_strtolower(StockDelivery::STATUSES[$delivery->status][0]).'; it cannot be delivered now.');
        }
        $this->scanned($delivery);
        $balance = self::balance($delivery->invoice);
        if ($balance > 0 && $delivery->payment_type === 'prepaid') {
            $this->fail('This invoice is prepaid and ₹'.number_format($balance, 2).' is still open. Record the payment in Accounts before delivering.');
        }
        if ($balance > 0 && $delivery->payment_type === 'cod' && empty($d['payment_mode'])) {
            $this->fail('Collect ₹'.number_format($balance, 2).' and choose how it was paid.');
        }
        if ($withoutOtp) {
            empty($d['note']) && $this->fail('Write why the delivery is confirmed without an OTP.');
        } else {
            Otp::check($delivery, $d['otp'] ?? null);
        }

        return DB::transaction(function () use ($delivery, $d, $withoutOtp, $balance) {
            $delivery = $this->lock($delivery, ['dispatched']);
            if ($balance > 0 && $delivery->payment_type === 'cod') {
                $sale = app(AccountsLedger::class)->invoice('manual:'.$delivery->invoice_id);
                app(AccountsEntry::class)->receive($sale, ['amount' => $balance, 'mode' => $d['payment_mode'], 'paid_on' => today()->toDateString(), 'reference' => $d['payment_reference'] ?? null, 'employee_id' => $delivery->delivery_person_id, 'remarks' => 'Collected on '.$delivery->delivery_number], true);
            }
            $delivery->update(['status' => 'delivered', 'delivered_at' => now(), 'delivered_by' => $this->staffId(), 'otp' => null, 'confirmation' => $withoutOtp ? 'office' : 'otp', 'confirmation_note' => $d['note'] ?? null, 'received_by_name' => $d['received_by_name'] ?? null, 'photos' => ($d['photos'] ?? []) ?: null]);
            foreach ($delivery->items as $item) {
                ProductSerial::whereIn('id', $item->serial_ids ?? [])->get()->each(fn ($s) => $s->update(['status' => 'delivered']));
            }
            $delivery->invoice->update(['fulfilment' => 'delivered']);
            app(WarrantyService::class)->createFromDelivery($delivery);

            return $delivery;
        });
    }

    /** The customer was not there or refused: the goods are back in the warehouse and still reserved for the invoice. */
    public function bringBack(StockDelivery $delivery, string $reason): void
    {
        DB::transaction(function () use ($delivery, $reason) {
            $delivery = $this->lock($delivery, ['dispatched']);
            foreach ($delivery->items as $item) {
                BranchStockService::change($item->product_id, $item->warehouse_id, $item->quantity, 'undelivered', $delivery, "Not delivered ({$delivery->delivery_number}): {$reason}");
                ProductSerial::whereIn('id', $item->serial_ids ?? [])->get()->each(fn ($s) => $s->update(['status' => 'reserved', 'warehouse_id' => $item->warehouse_id]));
            }
            $delivery->invoice->update(['fulfilment' => 'reserved']);
            $delivery->update(['status' => 'returned', 'close_reason' => $reason, 'otp' => null]);
        });
    }

    /** The goods stay reserved; another delivery can be assigned. */
    public function cancel(StockDelivery $delivery, string $reason): void
    {
        DB::transaction(fn () => $this->lock($delivery, ['assigned'])->update(['status' => 'cancelled', 'close_reason' => $reason]));
    }

    private function scanned(StockDelivery $delivery): void
    {
        if ($n = self::missing($delivery)) {
            $this->fail("Scan every unit first: {$n} not scanned yet.");
        }
    }

    private function lock(StockDelivery $delivery, array $statuses): StockDelivery
    {
        $delivery = StockDelivery::with(['items', 'invoice', 'customer'])->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
        if (! in_array($delivery->status, $statuses, true)) {
            $this->fail("{$delivery->delivery_number} is ".mb_strtolower(StockDelivery::STATUSES[$delivery->status][0]).'; this step is not possible now.');
        }

        return $delivery;
    }

    /** Office user, or the delivery person in the app. */
    private function staffId(): ?int
    {
        return auth('staff_web')->id() ?? auth('staff_api')->id();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['delivery' => $message]);
    }
}
