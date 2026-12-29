<?php

namespace App\Services\Warehouse;

use App\Http\Controllers\Warehouse\EngineerStockController;
use App\Models\DamagedStock;
use App\Models\EngineerStockLog;
use App\Models\Installation;
use App\Models\InvoiceItem;
use App\Models\OrderItem;
use App\Models\ProductSerial;
use App\Models\ScrapItem;
use App\Models\StockAdjustment;
use App\Models\StockDeliveryItem;
use App\Models\StockMovement;
use App\Models\StockReceiptItem;
use App\Models\StockReturn;
use App\Models\StockTransferItem;
use App\Models\Warranty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Everything that happened to one unit, collected from the documents it is on. */
class SerialHistory
{
    /** @return Collection<int,array{at:?Carbon,event:string,details:string,by:string}> oldest first */
    public static function of(ProductSerial $s): Collection
    {
        $id = $s->id;
        $events = collect();
        $add = function ($at, string $event, array $details, $by = null) use ($events) {
            if ($at) {
                $events->push(['at' => Carbon::parse($at), 'event' => $event, 'details' => implode(' · ', array_filter($details)), 'by' => $by ? trim($by->first_name.' '.$by->last_name) : '—', 'n' => $events->count()]);
            }
        };

        if ($receipt = $s->receipt) {
            $bill = $receipt->purchaseOrder;
            $add($bill?->purchase_date ?? $receipt->order?->po_date, 'Purchased', [$receipt->vendor?->displayName(), $bill ? 'Invoice '.$bill->invoice_number : null, $receipt->order?->po_number]);
            // The receipt date has no time; the unit itself was made when the GRN was submitted.
            $add($s->created_at, 'Received', [$receipt->receipt_number, $receipt->warehouse?->name], $receipt->receiver);
            if ($rack = self::firstRack($s)) {
                $add($s->created_at, 'Stored', ['Rack '.$rack]);
            }
        } else {
            $add($s->created_at, 'Added to stock', [$s->purchase_date ? 'Bought on '.$s->purchase_date->format('d M Y') : null, $s->vendor?->displayName()]);
        }
        foreach (StockMovement::with('staff')->where('product_id', $s->product_id)->where('movement_type', 'rack')->where('notes', 'like', $s->final_serial.' moved to %')->get() as $m) {
            $add($m->created_at, 'Stored', [ucfirst(str_replace($s->final_serial.' moved to ', '', $m->notes))], $m->staff);
        }
        foreach (StockAdjustment::with(['requester', 'warehouse'])->where('product_id', $s->product_id)->where('status', 'approved')->whereNotNull('serials')->get() as $a) {
            if (array_intersect((array) $a->serials, array_filter([$s->auto_generated_serial, $s->manual_serial]))) {
                $add($a->decided_at, $a->type === 'increase' ? 'Added by stock adjustment' : 'Removed by stock adjustment', [$a->adjustment_number, $a->warehouse?->name, $a->reason], $a->requester);
            }
        }
        foreach (StockTransferItem::with(['transfer', 'rack'])->whereJsonContains('serial_ids', $id)->get() as $i) {
            $t = $i->transfer;
            $way = $t->fromName().' → '.$t->toName();
            $add($t->created_at, 'Transfer requested', [$t->transfer_number, $way, $t->reason], $t->requester);
            $add($t->dispatched_at, 'Sent on transfer', [$t->transfer_number, $way], $t->dispatcher);
            $add($t->received_at, $s->status === 'lost' ? 'Transfer closed' : 'Transfer received', [$t->transfer_number, $t->toName(), $i->rack ? 'Rack '.$i->rack->label() : null], $t->receiver);
        }
        foreach (InvoiceItem::with(['invoice.customer', 'warehouse'])->whereJsonContains('serial_ids', $id)->get() as $i) {
            if ($i->invoice && $i->invoice->status !== 'draft') {
                $add($i->created_at, $i->invoice->fulfilment === 'legacy' ? 'Sold' : 'Reserved for sales invoice', [$i->invoice->invoice_number, self::name($i->invoice->customer), $i->invoice->status === 'cancelled' ? 'invoice cancelled later, unit released' : null]);
            }
        }
        foreach (OrderItem::where(fn ($q) => $q->where('product_serial_id', $id)->orWhereJsonContains('product_serial_ids', $id))->with('order.customer')->get() as $i) {
            if ($o = $i->order) {
                $add($o->created_at, 'Sold on website order', [$o->order_number, self::name($o->customer)]);
                $add($o->delivered_at, 'Delivered', [$o->order_number, self::name($o->customer), $o->received_by_name ? 'received by '.$o->received_by_name : null]);
            }
        }
        foreach (StockDeliveryItem::with(['delivery.invoice', 'delivery.customer', 'delivery.person', 'delivery.dispatcher', 'delivery.completer'])->whereJsonContains('serial_ids', $id)->get() as $i) {
            $d = $i->delivery;
            $add($d->dispatched_at, 'Issued for delivery', [$d->delivery_number, 'Invoice '.$d->invoice?->invoice_number, $d->person ? 'delivery person '.self::name($d->person) : null], $d->dispatcher);
            $add($d->delivered_at, 'Delivered', [$d->delivery_number, self::name($d->customer), $d->confirmation === 'office' ? 'confirmed by office: '.$d->confirmation_note : 'confirmed by customer OTP', $d->received_by_name ? 'received by '.$d->received_by_name : null], $d->completer);
            if ($d->status === 'returned') {
                $add($d->updated_at, 'Not delivered, back in warehouse', [$d->delivery_number, $d->close_reason]);
            }
        }
        foreach (EngineerStockLog::with(['stock.engineer', 'serviceRequest', 'warehouse', 'creator', 'device'])->whereJsonContains('serial_ids', $id)->get() as $l) {
            $add($l->created_at, ['issue' => 'Issued to engineer', 'consume' => 'Used on service'][$l->type] ?? EngineerStockController::TYPES[$l->type].' by engineer', [self::name($l->stock?->engineer), $l->stock?->issue_number, $l->serviceRequest ? 'Service request '.$l->serviceRequest->request_id : null, $l->device ? 'Device: '.$l->device->name : null, $l->type === 'consume' && $l->remarks === PartUsage::AUTO ? $l->remarks : null, $l->type === 'return' ? ['pending' => 'waiting for check', 'rejected' => 'refused', 'done' => 'accepted into '.$l->warehouse?->name][$l->status] : null], $l->creator);
        }
        foreach (Installation::with(['engineer', 'invoice', 'order', 'serviceRequest', 'customer'])->where('product_serial_id', $id)->where('status', '!=', 'cancelled')->get() as $j) {
            $add($j->created_at, 'Installation assigned', [$j->installation_number, self::name($j->engineer), $j->saleReference()]);
            $add($j->completed_at, 'Installed', [$j->installation_number, 'engineer '.self::name($j->engineer), self::name($j->customer), $j->serviceRequest ? 'Service request '.$j->serviceRequest->request_id : null], $j->engineer);
        }
        foreach (Warranty::with('claims')->where('product_serial_id', $id)->get() as $w) {
            $add($w->created_at, 'Customer warranty started', [$w->warranty_number, $w->customer_name, $w->start_date?->format('d M Y').' to '.$w->end_date?->format('d M Y')]);
            foreach ($w->claims as $c) {
                $add($c->received_date, 'Warranty claim', [$c->claim_number, $c->issue_description]);
                $add($c->repaired_date, $c->status === 'replaced' ? 'Replaced under warranty' : 'Repaired', [$c->claim_number, $c->service_center_name, $c->repair_notes, $c->status === 'replaced' && $c->new_serial_number ? 'customer got '.$c->new_serial_number : null]);
            }
        }
        foreach (StockReturn::with(['receiver', 'inspector', 'invoice', 'order', 'serviceRequest', 'rack'])->where('product_serial_id', $id)->get() as $x) {
            $add($x->created_at, 'Returned', [$x->return_number, 'from '.$x->reference(), $x->reason], $x->receiver);
            $add($x->inspected_at, 'Inspected: '.StockReturn::STATUSES[$x->status][0], [$x->return_number, $x->inspection_notes, $x->rack ? 'Rack '.$x->rack->label() : null], $x->inspector);
        }
        foreach (DamagedStock::with('logs.staff')->where('product_serial_id', $id)->get() as $d) {
            foreach ($d->logs as $l) {
                if ($l->status !== 'scrapped') {
                    $add($l->created_at, DamagedStock::STATUSES[$l->status][0] ?? $l->status, [$d->damage_number, $l->note], $l->staff);
                }
            }
        }
        foreach (ScrapItem::with('approver')->where('product_serial_id', $id)->get() as $x) {
            $add($x->scrapped_at, 'Scrapped', [$x->reason_for_scrap, $x->approved_by ? 'approved by '.self::name($x->approver) : null], $x->approver);
        }

        return $events->sort(fn ($a, $b) => [$a['at'], $a['n']] <=> [$b['at'], $b['n']])->values();
    }

    /** Rack the unit was put into on receipt. */
    public static function firstRack(ProductSerial $s): ?string
    {
        return $s->stock_receipt_id ? StockReceiptItem::with('rack')->where('stock_receipt_id', $s->stock_receipt_id)->where('product_id', $s->product_id)->first()?->rack?->label() : null;
    }

    /** Who has the unit now. */
    public static function custodian(ProductSerial $s): string
    {
        return match (true) {
            $s->status === 'with_engineer' => self::name($s->engineerStock?->engineer).' (engineer)',
            $s->status === 'in_transit' => 'On the way between warehouses',
            $s->status === 'dispatched' => 'Out for delivery',
            in_array($s->status, [...ProductSerial::WITH_CUSTOMER, 'used'], true) => $s->customerWarranty?->customer_name ?: (self::name(InvoiceStock::saleOf($s)['invoice']?->customer ?? InvoiceStock::saleOf($s)['order']?->customer) ?: 'Customer'),
            in_array($s->status, ['scrap', 'lost'], true) => 'Nobody, unit is closed',
            default => $s->warehouse ? $s->warehouse->name.($s->warehouse->branch ? ' · '.$s->warehouse->branch->name : '') : '—',
        };
    }

    private static function name(mixed $p): string
    {
        return $p ? trim($p->first_name.' '.$p->last_name) : '';
    }
}
