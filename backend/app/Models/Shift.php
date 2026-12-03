<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

use Illuminate\Support\Carbon;

class Shift extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'store_id',
        'position_id',
        'name',
        'code',
        'start_time',
        'end_time',
        'break_minutes',
        'is_active',
    ];

    protected $casts = [
        'break_minutes' => 'integer',
        'is_active' => 'boolean',
    ];

    public function intervalOn(string $day, ?string $timezone = null): array
    {
        $start = Carbon::parse($day.' '.$this->start_time, $timezone);
        $end = Carbon::parse($day.' '.$this->end_time, $timezone);

        return [$start, $end->lt($start) ? $end->addDay() : $end];
    }

    public function durationMinutes(): int
    {
        [$start, $end] = $this->intervalOn('2000-01-01');

        return (int) $start->diffInMinutes($end) - ($this->break_minutes ?? 0);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function workSchedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}