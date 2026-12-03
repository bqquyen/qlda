<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'shift_id',
        'store_id',
        'work_date',
        'check_in_time',
        'check_out_time',
        'status',
        'notes',
    ];

    protected $casts = [
        'attendance_version' => 'integer',
        'work_date' => 'date',
        'check_in_time' => 'string',
        'check_out_time' => 'string',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $schedule) {
            if ($schedule->isDirty(['employee_id', 'store_id', 'shift_id', 'work_date', 'status', 'check_in_time', 'check_out_time'])) {
                $schedule->attendance_version++;
            }
        });
    }

    public function scopeWithUnresolvedPunch(Builder $query): Builder
    {
        return $query->whereHas('attendance', fn (Builder $attendance) => $attendance
            ->whereColumn('attendances.employee_id', 'work_schedules.employee_id')
            ->where(fn (Builder $scope) => $scope->whereNull('attendances.shift_id')
                ->orWhereColumn('attendances.shift_id', 'work_schedules.shift_id'))
            ->whereNotNull('check_in_at')->whereNull('check_out_at'));
    }

    protected function workDate(): Attribute
    {
        return Attribute::set(fn ($value) => $this->asDateTime($value)->toDateString());
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class)->withTrashed();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function attendance(): HasOne
    {
        return $this->hasOne(Attendance::class);
    }
}
