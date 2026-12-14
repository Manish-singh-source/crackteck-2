<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvoiceItem extends Model
{
    //
    use SoftDeletes;

    protected $fillable = [
        'invoice_id',
        'product_id',
        'item_description',
        'quantity',
        'returned_quantity',
        'unit_price',
        'tax_rate',
        'line_total',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}


