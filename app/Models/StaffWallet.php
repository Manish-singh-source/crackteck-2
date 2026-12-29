<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StaffWallet extends Model
{
    use HasFactory;

    protected $table = 'staff_wallet';

    protected $fillable = [
        'staff_type',
        'staff_id',
        'amount',
        'reason',
        'receipt',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * Get the staff member associated with this wallet entry.
     */
    public function staff()
    {
        return $this->belongsTo(Staff::class, 'staff_id', 'id');
    }

    /**
     * Scope to filter by staff type.
     */
    public function scopeByStaffType($query, $staffType)
    {
        return $query->where('staff_type', $staffType);
    }

    /**
     * Scope to filter by staff ID.
     */
    public function scopeByStaffId($query, $staffId)
    {
        return $query->where('staff_id', $staffId);
    }

    /**
     * Scope to filter by status.
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /** Where a claim may go next: approve or reject, then pay. A paid claim never changes again. */
    public const NEXT = [
        'pending' => ['admin_approved', 'admin_rejected'],
        'admin_approved' => ['admin_rejected', 'paid'],
        'admin_rejected' => ['admin_approved'],
        'paid' => [],
    ];

    /** Stops a change to a paid claim, or a jump over the approval. */
    public function guardChange(?string $status = null): void
    {
        if ($this->status === 'paid') {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'This claim is already paid and cannot be changed.']);
        }
        if ($status !== null && $status !== $this->status && ! in_array($status, self::NEXT[$this->status] ?? [], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => $status === 'paid' ? 'Approve this claim before marking it paid.' : 'This claim cannot be moved to the selected status.']);
        }
    }

    /**
     * Check if the status is pending.
     */
    public function isPending()
    {
        return $this->status === 'pending';
    }

    /**
     * Check if the status is admin_approved.
     */
    public function isAdminApproved()
    {
        return $this->status === 'admin_approved';
    }

    /**
     * Check if the status is admin_rejected.
     */
    public function isAdminRejected()
    {
        return $this->status === 'admin_rejected';
    }

    /**
     * Check if the status is payed.
     */
    public function isPayed()
    {
        return $this->status === 'payed';
    }
}
