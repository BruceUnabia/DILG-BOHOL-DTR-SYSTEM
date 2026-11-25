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
        Schema::create('correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('attendance_record_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 32);
            $table->text('reason');
            $table->dateTime('proposed_time')->nullable();
            $table->dateTime('proposed_end_time')->nullable()->comment('Missing time-in: the matching time-out, if any');
            $table->string('proposed_details')->nullable();
            $table->json('original_values')->nullable()->comment('Snapshot of the attendance record when the request was filed');
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_notes')->nullable();
            $table->foreignId('resulting_attendance_record_id')->nullable()->constrained('attendance_records')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('correction_requests');
    }
};
