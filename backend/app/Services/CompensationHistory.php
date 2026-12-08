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

    // Only used to compare unchanged pre-5.2 confirmed snapshots.
    public function legacyEvidence(Employee $employee, ?string $basis, CarbonImmutable $from, CarbonImmutable $until): array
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

    public function employment(Employee $employee, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $timeline = $this->timeline('employees', $employee->id, $from, $until, includeFollowing: true);
        $position = $this->resolve($timeline, 'position_id');
        $basis = $this->resolve($timeline, 'pay_basis');

        return ['timeline' => $timeline, 'position' => $position, 'basis' => $basis];
    }

    public function evidence(array $employment, ?string $basis, CarbonImmutable $from, CarbonImmutable $until, bool $locked): array
    {
        $assignment = $employment['position'];
        $type = $employment['basis'];
        $positionId = $assignment['value'];
        $positions = $positionId === null || $assignment['conflicting'] || $assignment['changed']
            ? null
            : $this->timeline('positions', $positionId, $from, $until, includeFollowing: true, locked: $locked);
        $field = $basis === 'fixed' ? 'base_salary' : 'hourly_rate';
        $rate = $positions === null ? null : $this->resolve($positions, $field);
        $timeline = $employment['timeline'];
        $opening = $timeline['opening']['values'] ?? null;
        $typeConflict = $type['value'] !== null && $type['value'] !== $basis;
        $employmentChanged = $this->changed($timeline['changes'], ['position_id', 'pay_basis', 'hire_date', 'active', 'deleted_at']);
        $conflicting = $assignment['conflicting'] || $type['conflicting'] || ($rate['conflicting'] ?? false);
        $changed = $assignment['changed'] || $type['changed'] || ($rate['changed'] ?? false) || $typeConflict;
        $uniformRate = $rate !== null && ! $rate['changed'] && ! $rate['conflicting'] ? $rate['value'] : null;

        return [
            'employment' => $timeline,
            'historical_position_id' => $positionId,
            'position_rates' => $positions,
            'rate' => $uniformRate,
            'basis' => $type['value'],
            'hourly_basis_observed' => in_array('hourly', $type['observed'], true),
            'fixed_basis_observed' => in_array('fixed', $type['observed'], true),
            'conflicting' => $conflicting,
            'basis_conflicting' => $type['conflicting'],
            'changed' => $changed || ($basis === 'fixed' && $employmentChanged),
            'uniform' => ! $conflicting && ! $changed && $uniformRate !== null && $type['value'] === $basis
                && ($basis === 'hourly' || ($opening && $positions['opening'] && $opening['active'] && ! $opening['deleted_at']
                    && $opening['hire_date'] && $opening['hire_date'] <= $from->setTimezone(config('attendance.timezone'))->toDateString()
                    && ! $employmentChanged)),
        ];
    }

    private function resolve(array $timeline, string $field): array
    {
        // A later observation can document the preceding state through its before-value.
        $first = $timeline['changes'][0] ?? $timeline['following'];
        $start = $timeline['opening'] ? $timeline['opening']['values'] : ($first['prior'] ?? null);
        $initial = $current = $start[$field] ?? null;
        $observed = [$initial];
        $conflicting = false;
        $changed = false;

        foreach ($timeline['changes'] as $event) {
            $prior = $event['prior'][$field] ?? null;
            $conflicting = $conflicting || $prior !== $current;
            $observed[] = $prior;
            $current = $event['values'][$field] ?? null;
            $observed[] = $current;
            $changed = $changed || $initial !== $current;
        }
        $following = $timeline['following'];
        if ($following) {
            $prior = $following['prior'][$field] ?? null;
            $conflicting = $conflicting || $prior !== $current;
            $observed[] = $prior;
        }

        return [
            'value' => $initial,
            'observed' => $observed,
            'changed' => $changed,
            'conflicting' => $conflicting,
        ];
    }

    private function timeline(string $table, ?int $id, CarbonImmutable $from, CarbonImmutable $until, bool $includeFollowing = false, bool $locked = false): array
    {
        $events = AuditLog::where('table_name', $table)->where('record_id', $id)->where('action', 'compensation.observed');
        if ($locked) {
            $events->sharedLock();
        }
        $opening = (clone $events)->where('created_at', '<=', $from)->orderByDesc('created_at')->orderByDesc('id')->first();
        $changes = (clone $events)->where('created_at', '>', $from)->where('created_at', '<', $until)
            ->orderBy('created_at')->orderBy('id')->get();
        $timeline = ['opening' => $opening ? $this->snapshot($opening) : null, 'changes' => $changes->map($this->snapshot(...))->all()];
        if ($includeFollowing) {
            $following = $events->where('created_at', '>=', $until)->orderBy('created_at')->orderBy('id')->first();
            $timeline['following'] = $following ? $this->snapshot($following) : null;
        }

        return $timeline;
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
