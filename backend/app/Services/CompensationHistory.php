<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Position;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class CompensationHistory
{
    public function positionState(Position $position): array
    {
        return ['base_salary' => $position->base_salary, 'hourly_rate' => $position->hourly_rate];
    }

    public function employeeState(Employee $employee): array
    {
        return [
            'position_id' => $employee->position_id,
            'pay_basis' => $employee->pay_basis,
            'hire_date' => $employee->hire_date?->toDateString(),
            'active' => $employee->is_active,
            'deleted_at' => $employee->deleted_at?->toIso8601String(),
        ];
    }

    public function position(Position $position, Request $request, ?array $before = null): void
    {
        $this->record('positions', $position->id, $request, $before, $this->positionState($position));
    }

    public function employee(Employee $employee, Request $request, ?array $before = null): void
    {
        $this->record('employees', $employee->id, $request, $before, $this->employeeState($employee));
    }

    private function record(string $table, int $id, Request $request, ?array $before, array $after): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'compensation.observed',
            'table_name' => $table,
            'record_id' => $id,
            'old_values' => $before,
            'new_values' => $after,
            'ip_address' => $request->ip(),
        ]);
    }

    public function evidence(Employee $employee, ?string $basis, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $employment = $this->timeline('employees', $employee->id, $from, $until);
        $atStart = $employment['opening']['values'] ?? null;
        $positions = $this->timeline('positions', $atStart['position_id'] ?? $employee->position_id, $from, $until);
        $field = $basis === 'fixed' ? 'base_salary' : 'hourly_rate';
        $rate = $positions['opening']['values'][$field] ?? null;
        $employmentChanged = $this->changed($employment['changes'], ['position_id', 'pay_basis', 'hire_date', 'active', 'deleted_at']);
        $rateChanged = $this->changed($positions['changes'], [$field]);
        $basisConflict = ($atStart['pay_basis'] ?? null) !== null && $atStart['pay_basis'] !== $basis;

        return [
            'employment' => $employment,
            'position_rates' => $positions,
            'rate' => $rate,
            'changed' => $employmentChanged || $rateChanged || $basisConflict,
            'uniform' => $atStart && $atStart['pay_basis'] === $basis && $atStart['active'] && ! $atStart['deleted_at']
                && $atStart['hire_date'] && $atStart['hire_date'] <= $from->setTimezone(config('attendance.timezone'))->toDateString()
                && $rate !== null && ! $employmentChanged && ! $rateChanged,
        ];
    }

    private function timeline(string $table, ?int $id, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $events = AuditLog::where('table_name', $table)->where('record_id', $id)->where('action', 'compensation.observed');
        $opening = (clone $events)->where('created_at', '<=', $from)->orderByDesc('created_at')->orderByDesc('id')->first();
        $changes = $events->where('created_at', '>', $from)->where('created_at', '<', $until)
            ->orderBy('created_at')->orderBy('id')->get();

        return ['opening' => $opening ? $this->snapshot($opening) : null, 'changes' => $changes->map($this->snapshot(...))->all()];
    }

    private function snapshot(AuditLog $event): array
    {
        return [
            'id' => $event->id,
            'effective_at' => $event->created_at->toIso8601String(),
            'actor_id' => $event->user_id,
            'prior' => $event->old_values,
            'values' => $event->new_values,
        ];
    }

    private function changed(array $events, array $fields): bool
    {
        foreach ($events as $event) {
            if ($event['prior'] === null) {
                return true;
            }
            foreach ($fields as $field) {
                if ($event['prior'][$field] !== $event['values'][$field]) {
                    return true;
                }
            }
        }

        return false;
    }
}
