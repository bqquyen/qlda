<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShiftExchangeRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'from_employee_id',
        'to_employee_id',
        'work_schedule_id',
        'approved_by_id',
        'reason',
        'status',
        'admin_note',
        'store_id',
        'decided_at',
        'schedule_history',
        'target_schedule_id',
        'consent_version',
        'responded_at',
    ];

    protected $casts = [
        'decided_at' => 'immutable_datetime',
        'responded_at' => 'immutable_datetime',
        'schedule_history' => 'array',
    ];

    public function targetSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class);
    }

    public function fromEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_employee_id');
    }

    public function toEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }

    public function workSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }
}
