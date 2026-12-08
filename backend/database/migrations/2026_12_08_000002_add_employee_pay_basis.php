<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('pay_basis', 12)->nullable();
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['table_name', 'record_id', 'action', 'created_at'], 'audit_compensation_history');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_compensation_history');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('pay_basis');
        });
    }
};
