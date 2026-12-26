<?php

namespace App\Services\Warehouse;

use App\Jobs\SendFcmNotification;
use App\Models\EngineerHandover;
use App\Models\EngineerStock;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use App\Services\BranchStockService;
use App\Services\StaffAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issue of stock to an engineer: units are checked and set aside, the engineer confirms with an OTP, and only then
 * does the warehouse confirm the issue, which moves the units from warehouse stock to the engineer.
 */
class Handovers
{
    public function __construct(private EngineerStockService $engineers) {}

    /** @param  string[]  $codes */
    public function prepare(int $engineerId, Product $product, int $warehouseId, int $quantity, array $codes, array $extra, ?Part $part = null): EngineerHandover
    {
        $handover = DB::transaction(function () use ($engineerId, $product, $warehouseId, $quantity, $codes, $extra, $part) {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            if ($part) {
                $part = Part::whereKey($part->id)->lockForUpdate()->firstOrFail();
                if ($part->issued_at || EngineerHandover::where('request_part_id', $part->id)->whereIn('status', EngineerHandover::OPEN)->exists()) {
                    $this->fail('This request is already issued, or a handover is open for it.');
                }
                if ((int) $part->part_id !== (int) $product->id) {
                    $this->fail('The product must match the request.');
                }
                if ($quantity > (int) $part->requested_quantity) {
                    $this->fail("The engineer asked for {$part->requested_quantity}; you cannot issue more on this request.");
                }
            }
            $available = StockFigures::available($product->id, $warehouseId, ['part' => $part?->id]);
            if ($available < $quantity) {
                $this->fail("{$product->product_name}: only {$available} available in this warehouse, {$quantity} needed.");
            }
            $serials = Serials::pickInStock($product, $codes, $quantity, $warehouseId);
            Serials::reserve($serials);

            return EngineerHandover::create($extra + [
                'handover_number' => DocNumber::next('engineer_handovers', 'handover_number', 'HND'), 'engineer_id' => $engineerId, 'product_id' => $product->id, 'warehouse_id' => $warehouseId, 'request_part_id' => $part?->id,
                'quantity' => $quantity, 'serial_ids' => $serials->pluck('id')->all() ?: null, 'issue_date' => today(), 'created_by' => auth('staff_web')->id(),
            ]);
        });
        $this->sendOtp($handover);

        return $handover;
    }

    public function sendOtp(EngineerHandover $handover): void
    {
        if ($handover->status !== 'pending') {
            $this->fail('This handover does not need an OTP any more.');
        }
        $otp = Otp::issue($handover);
        $engineer = $handover->engineer;
        $title = 'Confirm stock handover';
        $body = "OTP {$otp}: {$handover->quantity} × {$handover->product?->product_name} ({$handover->handover_number}). Confirm only when you have the items in hand.";
        Otp::sms($engineer?->phone, $otp);
        try {
            $engineer?->notify(new CrmActivityNotification(['title' => $title, 'message' => $body, 'category' => 'engineer_stock', 'route_name' => 'engineer_handover', 'url' => null, 'created_at' => now()->toIso8601String()]));
            SendFcmNotification::dispatch([$handover->engineer_id], $title, $body, ['category' => 'engineer_handover', 'handover_id' => (string) $handover->id], []);
        } catch (\Throwable $e) {
            report($e); // the engineer also sees the handover in the app
        }
    }

    /** $via: 'app' (engineer's own phone) or 'office' (the engineer told the code to the storekeeper). */
    public function verify(EngineerHandover $handover, ?string $otp, string $via): void
    {
        $handover->refresh();
        if ($handover->status !== 'pending') {
            $this->fail('This handover is already '.mb_strtolower(EngineerHandover::STATUSES[$handover->status][0]).'.');
        }
        Otp::check($handover, $otp);
        $handover->update(['status' => 'verified', 'verified_at' => now(), 'verified_via' => $via, 'otp' => null]);
        if ($via === 'app') {
            StaffAlert::send('Handover confirmed by engineer', "{$handover->handover_number}: confirm the issue to update stock.", 'engineer_stock', 'engineer-stock.handover', [$handover->id]);
        }
    }

    /** Stock leaves the warehouse and moves to the engineer's account. */
    public function confirm(EngineerHandover $handover): EngineerHandover
    {
        return DB::transaction(function () use ($handover) {
            $handover = EngineerHandover::whereKey($handover->id)->lockForUpdate()->firstOrFail();
            if ($handover->status !== 'verified') {
                $this->fail($handover->status === 'pending' ? 'The engineer must confirm the OTP first.' : 'This handover is already closed.');
            }
            $product = Product::whereKey($handover->product_id)->lockForUpdate()->firstOrFail();
            $ids = $handover->serial_ids ?? [];
            $serials = ProductSerial::whereIn('id', $ids ?: [0])->where('status', 'reserved')->lockForUpdate()->get();
            if ($serials->count() !== count($ids)) {
                $this->fail('A unit of this handover is no longer set aside. Cancel the handover and start again.');
            }
            $part = $handover->requestPart;
            $isEngineer = Staff::whereKey($handover->engineer_id)->value('staff_role') === 'engineer';
            $stock = $isEngineer ? $this->engineers->hold($handover->engineer_id, $product, $handover->quantity, $serials, [
                'warehouse_id' => $handover->warehouse_id, 'request_part_id' => $part?->id, 'issue_date' => $handover->issue_date, 'issued_by' => $handover->created_by, 'remarks' => $handover->remarks ?: ($part ? 'Request #'.$part->id : null),
            ]) : null;
            // A delivery person carries the part to the customer: it is on its way, on nobody's stock account.
            $stock ?? $serials->each(fn ($s) => $s->update(['status' => 'dispatched', 'warehouse_id' => null]));
            $name = trim($handover->engineer?->first_name.' '.$handover->engineer?->last_name);
            BranchStockService::change($product->id, $handover->warehouse_id, -$handover->quantity, 'issue', $stock ?? $handover, "Issued to {$name} (".($stock?->issue_number ?? $handover->handover_number).')');
            $part?->update([
                'warehouse_id' => $handover->warehouse_id, 'issued_at' => now(), 'issued_by' => $handover->created_by, 'warehouse_approved_at' => $part->warehouse_approved_at ?? now(),
                'issued_serials' => $serials->map(fn ($s) => ['id' => $s->id, 'serial' => $s->final_serial])->values()->all() ?: null,
            ] + ($part->request_type === 'stock_in_hand' ? ['requested_quantity' => $handover->quantity, 'status' => 'picked', 'picked_at' => now()] : []));
            $handover->update(['status' => 'issued', 'engineer_stock_id' => $stock?->id]);

            return $handover;
        });
    }

    public function cancel(EngineerHandover $handover): void
    {
        DB::transaction(function () use ($handover) {
            $handover = EngineerHandover::whereKey($handover->id)->lockForUpdate()->firstOrFail();
            if (! in_array($handover->status, EngineerHandover::OPEN, true)) {
                $this->fail('This handover is already closed.');
            }
            Serials::release($handover->serial_ids ?? []);
            $handover->update(['status' => 'cancelled', 'otp' => null]);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['handover' => $message]);
    }
}
