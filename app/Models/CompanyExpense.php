<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Business expense (rent, utilities, salaries...) counted in the profit & loss. */
class CompanyExpense extends Model
{
    use SoftDeletes;

    public const CATEGORIES = [
        'rent' => 'Rent', 'utilities' => 'Electricity / Utilities', 'salaries' => 'Salaries & Wages', 'fuel_travel' => 'Fuel & Travel',
        'office' => 'Office Supplies', 'marketing' => 'Marketing', 'repairs' => 'Repairs & Maintenance', 'professional' => 'Professional Fees',
        'bank_charges' => 'Bank Charges', 'taxes' => 'Taxes & Licences', 'other' => 'Other',
    ];

    public const MODES = ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'upi' => 'UPI', 'card' => 'Card', 'cheque' => 'Cheque'];

    protected $fillable = ['expense_date', 'category', 'amount', 'payee', 'payment_mode', 'reference', 'notes', 'created_by', 'approval_status', 'payment_status', 'attachment'];

    protected $casts = ['expense_date' => 'date', 'amount' => 'decimal:2'];

    public function creator()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }
}
