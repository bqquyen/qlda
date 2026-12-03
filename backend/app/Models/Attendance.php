<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'work_schedule_id',
        'shift_id',
        'check_in_at',
        'check_out_at',
        'scheduled_start_at',
        'scheduled_end_at',
        'scheduled_break_minutes',
        'actual_work_seconds',
        'revision',
        'late_minutes',
        'early_leave_minutes',
        'overtime_minutes',
        'status',
        'notes',
    ];

    protected $casts = [
        'check_in_at' => 'immutable_datetime',
        'check_out_at' => 'immutable_datetime',
        'scheduled_start_at' => 'immutable_datetime',
        'scheduled_end_at' => 'immutable_datetime',
        'scheduled_break_minutes' => 'integer',
        'actual_work_seconds' => 'integer',
        'revision' => 'integer',
        'late_minutes' => 'integer',
        'early_leave_minutes' => 'integer',
        'overtime_minutes' => 'integer',
    ];

    public function matchesSchedule(WorkSchedule $schedule): bool
    {
        return $this->employee_id === $schedule->employee_id
            && ($this->shift_id === null || $this->shift_id === $schedule->shift_id);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function workSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
