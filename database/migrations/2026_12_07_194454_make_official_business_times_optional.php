<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('outside_work_records', function (Blueprint $table) {
            $table->time('start_time')->nullable()->change();
            $table->time('end_time')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('outside_work_records')->whereNull('start_time')->where('period', 'afternoon')->update(['start_time' => '13:00']);
        DB::table('outside_work_records')->whereNull('start_time')->update(['start_time' => '08:00']);
        DB::table('outside_work_records')->whereNull('end_time')->where('period', 'morning')->update(['end_time' => '12:00']);
        DB::table('outside_work_records')->whereNull('end_time')->update(['end_time' => '17:00']);

        Schema::table('outside_work_records', function (Blueprint $table) {
            $table->time('start_time')->change();
            $table->time('end_time')->change();
        });
    }
};
