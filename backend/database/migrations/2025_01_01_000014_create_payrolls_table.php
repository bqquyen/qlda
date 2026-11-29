<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('employees')->onDelete('restrict');
            $table->decimal('base_salary', 15, 0)->default(0);
            $table->decimal('overtime_pay', 15, 0)->default(0);
            $table->decimal('allowances', 15, 0)->default(0);
            $table->decimal('deductions', 15, 0)->default(0);
            $table->decimal('total_salary', 15, 0)->default(0);
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->unique(['payroll_period_id', 'employee_id']);
            $table->index(['payroll_period_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payrolls');
    }
};