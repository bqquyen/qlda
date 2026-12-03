<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['leave_requests', 'shift_exchange_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
                $table->dateTime('decided_at')->nullable();
                $table->json('schedule_history')->nullable();
                $table->index(['store_id', 'status']);
            });
        }

        Schema::table('work_schedules', function (Blueprint $table) {
            $table->foreignId('cancelled_by_leave_request_id')->nullable()->constrained('leave_requests')->restrictOnDelete();
        });

        Schema::table('shift_exchange_requests', function (Blueprint $table) {
            $table->foreignId('target_schedule_id')->nullable()->constrained('work_schedules')->restrictOnDelete();
            $table->string('consent_version', 64)->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->index(['target_schedule_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('work_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by_leave_request_id');
        });
        Schema::table('shift_exchange_requests', function (Blueprint $table) {
            $table->dropIndex(['target_schedule_id', 'status']);
            $table->dropConstrainedForeignId('target_schedule_id');
            $table->dropColumn(['consent_version', 'responded_at']);
        });
        foreach (['leave_requests', 'shift_exchange_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['store_id', 'status']);
                $table->dropConstrainedForeignId('store_id');
                $table->dropColumn(['decided_at', 'schedule_history']);
            });
        }
    }
};
