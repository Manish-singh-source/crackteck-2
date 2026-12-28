<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id', 'warehouse_id', 'movement_type', 'quantity', 'stock_before', 'stock_after',
        'reference_type', 'reference_id', 'created_by', 'notes',
    ];

    public const TYPES = [
        'in' => 'Stock in', 'out' => 'Stock out', 'grn' => 'Goods received', 'issue' => 'Issued to engineer', 'engineer_return' => 'Returned by engineer',
        'transfer_in' => 'Transfer in', 'transfer_out' => 'Transfer out', 'transfer_loss' => 'Missing in transfer', 'transfer_damage' => 'Damaged in transfer',
        'adjustment' => 'Stock adjustment', 'damage' => 'Moved to damaged', 'damage_restored' => 'Damaged unit back in stock',
        'order' => 'Online order', 'order_cancelled' => 'Online order cancelled, back in stock', 'order_branch' => 'Branch corrected at order pickup',
        'sale' => 'Dispatched to customer', 'sales_return' => 'Customer return restocked', 'undelivered' => 'Not delivered, back in stock', 'warranty_replacement' => 'Given as warranty replacement', 'rack' => 'Moved to rack', 'scrap' => 'Scrapped', 'return_received' => 'Customer return received',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    /** The document behind the movement. Older rows may name a table instead of a class. */
    public function document(): ?Model
    {
        static $known = [];
        $class = $this->reference_type;
        if (! $class || ! $this->reference_id || ! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $known[$class.':'.$this->reference_id] ??= $class::find($this->reference_id);
    }

    public function documentNumber(): string
    {
        $d = $this->document();
        foreach (['receipt_number', 'transfer_number', 'delivery_number', 'return_number', 'damage_number', 'issue_number', 'handover_number', 'adjustment_number', 'invoice_number', 'order_number', 'request_id'] as $field) {
            if ($d?->getAttribute($field)) {
                return (string) $d->getAttribute($field);
            }
        }

        return $this->reference_id && $this->reference_type ? class_basename($this->reference_type).' #'.$this->reference_id : '—';
    }

    /** @return array{0:string,1:string} source and destination */
    public function route(): array
    {
        $here = $this->warehouse?->name ?? 'Warehouse';
        $d = $this->document();
        $name = fn ($s) => $s ? trim($s->first_name.' '.$s->last_name) : 'Engineer';

        return match ($this->movement_type) {
            'grn' => [$d instanceof StockReceipt ? ($d->vendor?->displayName() ?? 'Vendor') : 'Vendor', $here],
            'issue' => [$here, $name($d?->engineer ?? null)],
            'engineer_return' => [$name($d?->engineer ?? null), $here],
            'transfer_in', 'transfer_out', 'transfer_loss', 'transfer_damage' => $d instanceof StockTransfer ? [$d->fromName(), $this->movement_type === 'transfer_loss' ? 'Missing' : $d->toName()] : [$here, $here],
            'order' => [$here, 'Customer'], 'order_cancelled' => ['Customer', $here],
            'sale' => [$here, 'Customer'], 'sales_return', 'undelivered', 'return_received' => ['Customer', $here], 'warranty_replacement' => [$here, 'Customer'],
            'damage' => [$here, 'Damaged stock'], 'damage_restored' => ['Damaged stock', $here], 'scrap' => [$here, 'Scrap'], 'rack' => [$here, $here],
            default => $this->stock_after >= $this->stock_before ? [$this->movement_type === 'adjustment' ? 'Adjustment' : 'Outside', $here] : [$here, $this->movement_type === 'adjustment' ? 'Adjustment' : 'Outside'],
        };
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->movement_type] ?? ucfirst(str_replace('_', ' ', $this->movement_type));
    }
}
