<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_exchange_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_employee_id')->constrained('employees')->onDelete('cascade');
            $table->foreignId('to_employee_id')->constrained('employees')->onDelete('cascade');
            $table->foreignId('work_schedule_id')->constrained('work_schedules')->onDelete('cascade');
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->onDelete('set null');
            $table->text('reason');
            $table->string('status')->default('pending');
            $table->text('admin_note')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['from_employee_id', 'to_employee_id', 'status'], 'ser_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_exchange_requests');
    }
};