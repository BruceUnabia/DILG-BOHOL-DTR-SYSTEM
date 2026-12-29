<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['correction_requests', 'outside_work_records'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('rejection_reason')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['correction_requests', 'outside_work_records'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('rejection_reason');
            });
        }
    }
};
