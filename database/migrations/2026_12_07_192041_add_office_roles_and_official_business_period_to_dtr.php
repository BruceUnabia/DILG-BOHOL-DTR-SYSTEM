<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('workplace_id')->nullable()->constrained()->nullOnDelete();
        });

        DB::table('users')->where('role', 'admin')->update(['role' => 'hr']);

        Schema::table('outside_work_records', function (Blueprint $table) {
            $table->string('period', 20)->nullable();
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->text('face_template')->nullable();
        });
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->timestamp('face_verified_at')->nullable();
        });

        Schema::table('access_codes', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->change();
            $table->foreignId('permanent_workplace_id')->nullable()->unique()->constrained('workplaces')->cascadeOnDelete();
        });

        foreach (['outside_work_records', 'correction_requests'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('endorsed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('endorsed_at')->nullable();
                $table->string('endorsement_notes', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['outside_work_records', 'correction_requests'] as $tableName) {
            DB::table($tableName)->where('status', 'endorsed')->update(['status' => 'pending']);
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('endorsed_by');
                $table->dropColumn(['endorsed_at', 'endorsement_notes']);
            });
        }

        DB::table('access_codes')->whereNull('expires_at')->update(['expires_at' => now()]);
        Schema::table('access_codes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('permanent_workplace_id');
            $table->timestamp('expires_at')->change();
        });

        Schema::table('outside_work_records', function (Blueprint $table) {
            $table->dropColumn('period');
        });
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('face_verified_at');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('face_template');
        });

        DB::table('users')->where('role', 'hr')->update(['role' => 'admin']);
        DB::table('users')->where('role', 'pd')->update(['role' => 'employee']);
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workplace_id');
        });
    }
};
