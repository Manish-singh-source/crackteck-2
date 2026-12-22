<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    public const STATUSES = [
        'present' => 'Present',
        'absent' => 'Absent',
        'half_day' => 'Half Day',
        'leave' => 'Leave',
        'holiday' => 'Holiday',
    ];

    protected $fillable = [
        'staff_id', 'attendance_date', 'check_in', 'check_out', 'session_started_at',
        'working_minutes', 'status', 'source', 'remarks', 'marked_by',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'check_in' => 'datetime',
            'check_out' => 'datetime',
            'session_started_at' => 'datetime',
            'working_minutes' => 'integer',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'marked_by');
    }

    /** Worked time as "7h 30m", including a still-open app session. */
    public function getWorkingLabelAttribute(): string
    {
        $minutes = $this->working_minutes;
        if ($this->session_started_at && $this->attendance_date?->isToday()) {
            $minutes += (int) $this->session_started_at->diffInMinutes(now());
        }

        return $minutes > 0 ? intdiv($minutes, 60).'h '.($minutes % 60).'m' : '—';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
