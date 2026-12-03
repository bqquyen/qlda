<?php

namespace App\Http\Resources;

use App\Services\AttendanceClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    public function __construct($resource, private CarbonImmutable $now)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $clock = app(AttendanceClock::class);
        [$start, $end] = $clock->interval($this->resource);
        $record = $clock->record($this->resource);
        $breakMinutes = $record?->scheduled_break_minutes ?? $this->shift->break_minutes ?? 0;
        $in = $record?->check_in_at;
        $out = $record?->check_out_at;

        return [
            'id' => $record?->id,
            'schedule_id' => $this->id,
            'work_date' => $this->work_date->toDateString(),
            'employee' => ['id' => $this->employee_id, 'code' => $this->employee?->employee_code, 'name' => $this->employee?->user?->name],
            'store' => ['id' => $this->store_id, 'name' => $this->store?->name],
            'shift' => ['id' => $this->shift_id, 'name' => $this->shift->name],
            'scheduled_start_at' => $start->toIso8601String(),
            'scheduled_end_at' => $end->toIso8601String(),
            'scheduled_break_minutes' => $breakMinutes,
            'scheduled_work_seconds' => max(0, $end->timestamp - $start->timestamp - 60 * $breakMinutes),
            'check_in_at' => $in?->toIso8601String(),
            'check_out_at' => $out?->toIso8601String(),
            'actual_work_seconds' => $record?->actual_work_seconds
                ?? ($in && $out && $out->gte($in) ? $out->timestamp - $in->timestamp : null),
            'late_minutes' => $in ? $record->late_minutes : null,
            'early_leave_minutes' => $in && $out ? $record->early_leave_minutes : null,
            'status' => $clock->state($this->resource, $this->now),
            'revision' => $record?->revision ?? 0,
        ];
    }
}
