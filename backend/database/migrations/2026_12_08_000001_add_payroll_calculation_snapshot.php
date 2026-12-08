<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('actual_work_seconds')->nullable();
            $table->string('pay_basis', 12)->nullable();
            $table->decimal('hourly_rate', 15, 0)->nullable();
            $table->json('calculation_inputs')->nullable();
            $table->string('source_hash', 64)->nullable();
        });
        Schema::create('payroll_attendance_allocations', function (Blueprint $table) {
            $table->foreignId('attendance_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('payroll_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_attendance_allocations');
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('store_id');
            $table->dropColumn(['actual_work_seconds', 'pay_basis', 'hourly_rate', 'calculation_inputs', 'source_hash']);
        });
    }
};
