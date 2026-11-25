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
        Schema::create('attendance_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();

            $table->string('original_filename');
            $table->string('processed_filename');
            $table->string('storage_path');
            $table->string('mime_type', 64);
            $table->unsignedInteger('file_size');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('sha256', 64)->comment('Hash of the processed, watermarked file');
            $table->char('original_sha256', 64)->comment('Hash of the file as received');
            $table->dateTime('received_at')->comment('Server receipt time, not proof of capture time');

            $table->string('upload_status', 24)->default('awaiting_upload')->index();
            $table->string('review_status', 24)->default('pending_review')->index();
            $table->string('drive_file_id')->nullable()->index();
            $table->string('drive_folder_id')->nullable();
            $table->string('drive_folder_path')->nullable();
            $table->string('drive_web_view_link', 512)->nullable();
            $table->string('drive_md5_checksum', 32)->nullable();
            $table->dateTime('uploaded_at')->nullable();
            $table->unsignedSmallInteger('upload_attempts')->default(0);
            $table->dateTime('last_upload_attempt_at')->nullable();
            $table->text('last_upload_error')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_photos');
    }
};
