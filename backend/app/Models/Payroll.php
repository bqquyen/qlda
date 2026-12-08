<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payroll extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_period_id',
        'employee_id',
        'store_id',
        'actual_work_seconds',
        'pay_basis',
        'hourly_rate',
        'calculation_inputs',
        'source_hash',
        'base_salary',
        'overtime_pay',
        'allowances',
        'deductions',
        'total_salary',
        'status',
    ];

    protected $hidden = ['calculation_inputs', 'source_hash'];

    protected $appends = ['employee_name', 'employee_code', 'store_name', 'review_version', 'reconciliation_count', 'zero_rate', 'period_ends_at', 'unfinished_until'];

    public function getReviewVersionAttribute(): ?string
    {
        if ($this->source_hash === null || $this->status !== 'draft') {
            return null;
        }

        $inputs = $this->calculation_inputs;

        return hash('sha256', json_encode([
            $this->source_hash, $this->store_id, $inputs['payroll_store_name'], $inputs['period_rate'], $inputs['manual_fixed_amount'],
            $inputs['compensation_reason'], $inputs['adjustment_reason'], $inputs['submitted_period_rate'] ?? null,
            array_map(fn ($issue) => [$issue['attendance_id'] ?? null, $issue['schedule_id'] ?? null, $issue['reason']], $inputs['issues']), $this->allowances, $this->deductions,
        ], JSON_THROW_ON_ERROR));
    }

    public function getPeriodEndsAtAttribute(): ?string
    {
        return $this->status === 'draft' ? ($this->calculation_inputs['period_ends_at'] ?? null) : null;
    }

    public function getUnfinishedUntilAttribute(): ?string
    {
        return $this->status === 'draft' ? ($this->calculation_inputs['unfinished_until'] ?? null) : null;
    }

    public function getReconciliationCountAttribute(): int
    {
        return count($this->calculation_inputs['issues'] ?? []);
    }

    public function getZeroRateAttribute(): bool
    {
        return $this->calculation_inputs['zero_rate'] ?? false;
    }

    public function getEmployeeNameAttribute(): ?string
    {
        return $this->calculation_inputs['employee_name'] ?? null;
    }

    public function getEmployeeCodeAttribute(): ?string
    {
        return $this->calculation_inputs['employee_code'] ?? null;
    }

    public function getStoreNameAttribute(): ?string
    {
        return $this->calculation_inputs['payroll_store_name'] ?? null;
    }

    protected $casts = [
        'actual_work_seconds' => 'integer',
        'calculation_inputs' => 'array',
        'hourly_rate' => 'decimal:0',
        'base_salary' => 'decimal:0',
        'overtime_pay' => 'decimal:0',
        'allowances' => 'decimal:0',
        'deductions' => 'decimal:0',
        'total_salary' => 'decimal:0',
    ];

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function details(): HasMany
    {
        return $this->hasMany(PayrollDetail::class);
    }
}
