<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('attendances')->select('work_schedule_id')->whereNotNull('work_schedule_id')
            ->groupBy('work_schedule_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Resolve duplicate attendance records for the same work schedule before applying Phase 4B.');
        }

        Schema::table('attendances', function (Blueprint $table) {
            $table->unique('work_schedule_id');
            $table->dateTime('scheduled_start_at')->nullable();
            $table->dateTime('scheduled_end_at')->nullable();
            $table->unsignedSmallInteger('scheduled_break_minutes')->nullable();
            $table->unsignedInteger('actual_work_seconds')->nullable();
            $table->unsignedInteger('revision')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' && ! Schema::hasIndex('attendances', 'attendances_work_schedule_id_foreign')) {
            // MySQL replaces the implicit foreign-key index with the unique one.
            Schema::table('attendances', fn (Blueprint $table) => $table->index('work_schedule_id', 'attendances_work_schedule_id_foreign'));
        }

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique(['work_schedule_id']);
            $table->dropColumn([
                'scheduled_start_at', 'scheduled_end_at', 'scheduled_break_minutes', 'actual_work_seconds', 'revision',
            ]);
        });
    }
};
