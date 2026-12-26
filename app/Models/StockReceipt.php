<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Goods received against a vendor purchase bill. */
class StockReceipt extends Model
{
    protected $fillable = ['receipt_number', 'vendor_purchase_order_id', 'purchase_order_id', 'vendor_id', 'warehouse_id', 'status', 'received_at', 'received_by', 'challan_number', 'notes', 'attachment'];

    protected $casts = ['received_at' => 'datetime'];

    public function items()
    {
        return $this->hasMany(StockReceiptItem::class);
    }

    /** The purchase order the goods came against (null for a direct purchase / vendor bill). */
    public function order()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** PO number or vendor invoice number. */
    public function reference(): string
    {
        return implode(' / ', array_filter([$this->order?->po_number, $this->purchaseOrder?->invoice_number])) ?: '—';
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(VendorPurchaseOrder::class, 'vendor_purchase_order_id');
    }

    public function receiver()
    {
        return $this->belongsTo(Staff::class, 'received_by');
    }

    /** GRN-YYYYMM-0001 */
    public static function nextNumber(): string
    {
        $prefix = 'GRN-'.now()->format('Ym').'-';
        $last = static::where('receipt_number', 'like', $prefix.'%')->orderByDesc('receipt_number')->value('receipt_number');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
