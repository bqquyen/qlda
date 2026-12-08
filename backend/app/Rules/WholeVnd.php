<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class WholeVnd implements ValidationRule
{
    public const FIELDS = ['base_salary', 'hourly_rate', 'period_rate', 'manual_fixed_amount', 'allowances', 'deductions'];

    public const MAX = '999999999999999';

    public bool $implicit = true;

    public function __construct(private bool $allowNull = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null && $this->allowNull) {
            return;
        }

        if ((! is_int($value) && ! is_string($value)) || ! preg_match('/\A[0-9]+\z/', (string) $value)
            || strlen(self::canonical($value)) > strlen(self::MAX)) {
            $fail('Nhập số tiền nguyên không âm, tối đa 999.999.999.999.999 ₫.');
        }
    }

    public static function canonical(int|string $value): string
    {
        $digits = ltrim((string) $value, '0');

        return $digits === '' ? '0' : $digits;
    }
}
