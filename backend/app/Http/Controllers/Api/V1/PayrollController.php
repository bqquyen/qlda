<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Store;
use App\Policies\PayrollPolicy;
use App\Rules\WholeVnd;
use App\Services\PayrollInputs;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayrollController extends BaseController
{
    public function index(Request $request, PayrollPolicy $policy)
    {
        abort_if($request->user()->isManager(), 403);
        $data = $request->validate(['payroll_period_id' => ['sometimes', 'integer', 'min:1']]);
        $query = $policy->scope(Payroll::query(), $request->user())
            ->with(['payrollPeriod', 'employee:id,user_id,employee_code', 'employee.user:id,name'])
            ->when(isset($data['payroll_period_id']), fn ($query) => $query->where('payroll_period_id', $data['payroll_period_id']))
            ->orderByDesc(PayrollPeriod::select('start_date')->whereColumn('payroll_periods.id', 'payrolls.payroll_period_id'))
            ->orderByDesc('id');

        return $this->paginatedResponse($query->paginate(25));
    }

    public function show(Request $request, int $payroll, PayrollPolicy $policy, PayrollInputs $inputs)
    {
        abort_if($request->user()->isManager(), 403);
        $row = $policy->scope(Payroll::query(), $request->user())
            ->with(['payrollPeriod', 'employee:id,user_id,employee_code', 'employee.user:id,name', 'details'])->findOrFail($payroll);
        $data = $row->toArray();
        if ($request->user()->isAdmin()) {
            $employee = Employee::withTrashed()->findOrFail($row->employee_id);
            $version = $row->status === 'draft' ? 3 : ($row->calculation_inputs['version'] ?? 3);
            $current = $inputs->collect($row->payrollPeriod, $employee, $row->pay_basis, version: $version);
            $data['calculation_inputs'] = $row->calculation_inputs;
            $data['confirmation_blocker'] = $row->status === 'draft' ? $inputs->confirmationBlocker($current) : null;
            if (($row->calculation_inputs['version'] ?? null) === 1 && $row->status !== 'draft') {
                unset($current['schedules'], $current['period_ends_at'], $current['unfinished_until'], $current['compensation_history']);
                $current['version'] = 1;
                $current['issues'] = array_values(array_filter($current['issues'], fn ($issue) => $issue['reason'] !== 'schedule_attendance_missing'));
            }
            $data['source_changed'] = $row->source_hash === null ? null : $row->source_hash !== $inputs->hash($current);
        }

        return $this->successResponse($data);
    }

    public function store(Request $request, PayrollInputs $inputs)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'payroll_period_id' => ['required', 'integer', 'min:1'],
            'employee_id' => ['required', 'integer', 'min:1'],
            'payroll_store_id' => ['required', 'integer', 'min:1'],
            'pay_basis' => ['required', Rule::in(['hourly', 'fixed'])],
            'period_rate' => ['sometimes', new WholeVnd(allowNull: true)],
            'manual_fixed_amount' => ['sometimes', new WholeVnd(allowNull: true), 'prohibited_unless:pay_basis,fixed'],
            'compensation_reason' => ['nullable', 'required_with:period_rate,manual_fixed_amount', 'string', 'max:1000'],
            'allowances' => ['sometimes', new WholeVnd],
            'deductions' => ['sometimes', new WholeVnd],
            'adjustment_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $payroll = DB::transaction(function () use ($data, $inputs, $request) {
            $period = PayrollPeriod::lockForUpdate()->findOrFail($data['payroll_period_id']);
            $employee = Employee::withTrashed()->lockForUpdate()->findOrFail($data['employee_id']);
            abort_if($period->status !== 'open', 422, 'Kỳ lương đã đóng.');
            abort_if($employee->hire_date?->gt($period->end_date), 422, 'Nhân viên chưa vào làm trong kỳ này.');

            $keys = ['employee_id' => $employee->id];
            $existing = $period->payrolls()->where($keys)->lockForUpdate()->first();
            abort_if($existing && $existing->status !== 'draft', 422, 'Chỉ có thể tính lại bảng lương nháp.');

            $store = Store::withTrashed()->findOrFail($data['payroll_store_id']);
            $current = $inputs->collect($period, $employee, $data['pay_basis'], locked: true);
            $seconds = $current['seconds'];
            $submittedRate = isset($data['period_rate']) ? WholeVnd::canonical($data['period_rate']) : null;
            $rate = $submittedRate;
            $manualAmount = isset($data['manual_fixed_amount']) ? WholeVnd::canonical($data['manual_fixed_amount']) : null;
            $hourly = $data['pay_basis'] === 'hourly';
            $fullMonth = $period->start_date->isSameDay($period->start_date->copy()->startOfMonth())
                && $period->end_date->isSameDay($period->start_date->copy()->endOfMonth());
            $previousInputs = $existing?->calculation_inputs;
            $compensationChanged = ($previousInputs['compensation_change_seen'] ?? false)
                || ($previousInputs && ($existing->pay_basis !== $data['pay_basis']
                    || $previousInputs['position_id'] !== $current['position_id']
                    || $previousInputs['current_position_rate'] !== $current['current_position_rate']));
            $evidence = $current['compensation_history'];
            $compensationChanged = $compensationChanged || $evidence['changed'];
            $issues = $current['issues'];
            if ($hourly) {
                if ($evidence['conflicting'] || $evidence['changed']) {
                    $issues[] = ['reason' => 'hourly_history_ambiguous'];
                } else {
                    if ($evidence['historical_position_id'] === null) {
                        $issues[] = ['reason' => 'missing_historical_position'];
                    } elseif ($evidence['rate'] === null) {
                        $issues[] = ['reason' => 'missing_historical_hourly_rate'];
                    }
                    if ($evidence['basis'] === null) {
                        $issues[] = ['reason' => 'missing_historical_pay_basis'];
                    }
                }
                if ($evidence['rate'] !== null && $submittedRate !== null && $submittedRate !== $evidence['rate']) {
                    $issues[] = ['reason' => 'historical_rate_mismatch'];
                }
                $rate = $evidence['rate'];
            } else {
                abort_if(($evidence['basis_conflicting'] || ! $evidence['fixed_basis_observed'])
                    && ($evidence['hourly_basis_observed'] || $existing?->pay_basis === 'hourly'), 422,
                    'Không thể dùng lương cố định để thay thế bảng lương theo giờ chưa đối soát.');
                if ($manualAmount === null && $evidence['uniform']) {
                    if ($rate === null) {
                        $rate = $evidence['rate'];
                    } elseif ($rate !== $evidence['rate'] && ! $compensationChanged) {
                        $issues[] = ['reason' => 'historical_rate_mismatch'];
                    }
                }
            }
            if (! $hourly && $rate === null && $manualAmount === null) {
                $issues[] = ['reason' => 'missing_historical_compensation'];
            }
            if (! $hourly && $manualAmount === null && (! $fullMonth || $compensationChanged || ! $evidence['uniform'])) {
                $issues[] = ['reason' => 'manual_fixed_review_required'];
            }

            $base = $hourly
                ? BigDecimal::of($rate ?? 0)->multipliedBy($seconds)->dividedBy(3600, 0, RoundingMode::HalfUp)
                : BigDecimal::of($manualAmount ?? $rate ?? 0);
            $allowances = WholeVnd::canonical($data['allowances'] ?? 0);
            $deductions = WholeVnd::canonical($data['deductions'] ?? 0);
            if (($allowances > 0 || $deductions > 0) && blank($data['adjustment_reason'] ?? null)) {
                throw ValidationException::withMessages(['adjustment_reason' => 'Nhập lý do phụ cấp hoặc khấu trừ.']);
            }
            $total = $base->plus($allowances)->minus($deductions);
            abort_if($total->isNegative() || $total->isGreaterThan(WholeVnd::MAX)
                || $base->isGreaterThan(WholeVnd::MAX), 422, 'Số tiền lương vượt giới hạn cho phép.');

            $row = $period->payrolls()->updateOrCreate($keys, [
                'store_id' => $store->id,
                'actual_work_seconds' => $seconds,
                'pay_basis' => $data['pay_basis'],
                'hourly_rate' => $hourly ? $rate : null,
                'base_salary' => (string) $base,
                'overtime_pay' => 0,
                'allowances' => $allowances,
                'deductions' => $deductions,
                'total_salary' => (string) $total,
                'source_hash' => $inputs->hash($current),
                'calculation_inputs' => [
                    ...$current,
                    'issues' => $issues,
                    'compensation_change_seen' => $compensationChanged,
                    'zero_rate' => ($manualAmount ?? $rate) === '0',
                    'payroll_store_id' => $store->id,
                    'payroll_store_name' => $store->name,
                    'period_rate' => $rate,
                    'submitted_period_rate' => $submittedRate,
                    'manual_fixed_amount' => $manualAmount,
                    'compensation_reason' => $data['compensation_reason'] ?? null,
                    'adjustment_reason' => $data['adjustment_reason'] ?? null,
                ],
                'status' => 'draft',
            ]);
            if ($existing?->review_version !== $row->review_version) {
                $this->audit($request, $row, 'calculated', $existing);
            }

            return $row;
        }, 3);

        return $this->successResponse($payroll, $payroll->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, int $payroll, PayrollInputs $inputs)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'paid'])],
            'review_version' => ['required_if:status,confirmed', 'string', 'size:64'],
        ]);
        $status = $data['status'];
        $target = Payroll::findOrFail($payroll);

        return $this->successResponse(DB::transaction(function () use ($target, $status, $data, $request, $inputs) {
            $period = PayrollPeriod::lockForUpdate()->findOrFail($target->payroll_period_id);
            $employee = Employee::withTrashed()->lockForUpdate()->findOrFail($target->employee_id);
            $row = Payroll::lockForUpdate()->findOrFail($target->id);
            if ($row->status === $status) {
                return $row;
            }

            abort_if($period->status === 'locked' || $row->status !== ($status === 'confirmed' ? 'draft' : 'confirmed'),
                422, 'Không thể chuyển trạng thái bảng lương.');
            if ($status === 'confirmed') {
                abort_if($row->review_version !== $data['review_version'], 409, 'Bảng lương nháp đã thay đổi. Hãy mở lại để kiểm tra.');
                $this->confirmInputs($row, $period, $employee, $inputs);
            }

            $previous = clone $row;
            $row->update(['status' => $status]);
            $this->audit($request, $row, $status, $previous);

            return $row;
        }, 3));
    }

    private function confirmInputs(Payroll $row, PayrollPeriod $period, Employee $employee, PayrollInputs $inputs): void
    {
        $current = $inputs->collect($period, $employee, $row->pay_basis, locked: true);
        $blocker = $inputs->confirmationBlocker($current);
        if ($blocker !== null) {
            throw ValidationException::withMessages(['status' => match ($blocker) {
                'payroll_period_open' => 'Kỳ lương chưa kết thúc theo giờ Việt Nam.',
                default => 'Ca làm chưa kết thúc hoặc vẫn còn thời gian chấm công ra, kể cả ca qua đêm.',
            }]);
        }
        abort_if($row->source_hash !== $inputs->hash($current), 409,
            'Dữ liệu nguồn đã thay đổi. Hãy tính lại bảng lương trước khi xác nhận.');
        abort_if($row->calculation_inputs['issues'] !== [], 422, 'Cần đối soát chấm công hoặc thông tin lương trước khi xác nhận.');

        $overlap = Payroll::where('employee_id', $employee->id)
            ->whereKeyNot($row->id)->whereIn('status', ['confirmed', 'paid'])
            ->whereHas('payrollPeriod', fn ($query) => $query
                ->whereDate('start_date', '<=', $current['end_date'])->whereDate('end_date', '>=', $current['start_date']))->exists();
        abort_if($overlap, 422, 'Nhân viên đã có bảng lương được xác nhận trong khoảng ngày này.');

        $ids = array_column($current['attendance'], 'id');
        if ($ids !== []) {
            abort_if(DB::table('payroll_attendance_allocations')->whereIn('attendance_id', $ids)->exists(),
                422, 'Lượt chấm công đã được tính trong một bảng lương khác.');
            DB::table('payroll_attendance_allocations')->insert(array_map(
                fn (int $id) => ['attendance_id' => $id, 'payroll_id' => $row->id], $ids
            ));
        }
    }

    private function audit(Request $request, Payroll $row, string $action, ?Payroll $previous): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'table_name' => 'payrolls',
            'record_id' => $row->id,
            'action' => "payrolls.$action",
            'old_values' => $previous?->getAttributes(),
            'new_values' => $row->getAttributes(),
            'ip_address' => $request->ip(),
        ]);
    }
}
