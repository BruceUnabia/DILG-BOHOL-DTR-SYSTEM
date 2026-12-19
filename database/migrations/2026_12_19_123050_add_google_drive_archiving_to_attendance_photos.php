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
        Schema::table('google_drive_connections', function (Blueprint $table) {
            $table->string('google_account_id')->nullable()->unique();
            $table->timestamp('tested_at')->nullable();
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->string('last_error')->nullable();
            $table->unsignedBigInteger('quota_used')->nullable();
            $table->unsignedBigInteger('quota_limit')->nullable();
            $table->timestamp('quota_checked_at')->nullable();
        });

        Schema::table('attendance_photos', function (Blueprint $table) {
            $table->foreignId('drive_connection_id')->nullable()->constrained('google_drive_connections')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('local_deleted_at')->nullable();
            $table->timestamp('last_remote_check_at')->nullable();
            $table->string('remote_status', 24)->nullable();
            $table->char('drive_sha256_checksum', 64)->nullable();
            $table->index(['local_deleted_at', 'verified_at']);
        });

        Schema::create('photo_transfer_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drive_connection_id')->constrained('google_drive_connections')->restrictOnDelete();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trigger_type', 16);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });

        Schema::create('photo_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('photo_transfer_batches')->cascadeOnDelete();
            $table->foreignId('photo_id')->constrained('attendance_photos')->restrictOnDelete();
            $table->string('status', 16)->default('queued');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('bytes')->default(0);
            $table->string('error')->nullable();
            $table->timestamps();
            $table->unique(['batch_id', 'photo_id']);
            $table->index(['status', 'updated_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('photo_transfer_items');
        Schema::dropIfExists('photo_transfer_batches');
        Schema::table('attendance_photos', function (Blueprint $table) {
            $table->dropIndex(['local_deleted_at', 'verified_at']);
            $table->dropConstrainedForeignId('drive_connection_id');
            $table->dropColumn(['verified_at', 'local_deleted_at', 'last_remote_check_at', 'remote_status', 'drive_sha256_checksum']);
        });
        Schema::table('google_drive_connections', function (Blueprint $table) {
            $table->dropUnique(['google_account_id']);
            $table->dropColumn(['google_account_id', 'tested_at', 'enabled_at', 'paused_at', 'last_error', 'quota_used', 'quota_limit', 'quota_checked_at']);
        });
    }
};
