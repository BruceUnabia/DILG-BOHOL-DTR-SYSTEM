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
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number', 32)->nullable()->unique();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('workplace_id')->constrained()->restrictOnDelete();
            $table->foreignId('access_code_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            $table->string('source', 16)->default('scan');

            // For TIME-OUT rows: the TIME-IN they close. Unique, so a time-in can only be closed once.
            $table->foreignId('paired_time_in_id')->nullable()->unique()
                ->constrained('attendance_records')->nullOnDelete();

            $table->dateTime('recorded_at')->comment('Official server timestamp, never modified');
            $table->dateTime('effective_at')->comment('Equals recorded_at unless changed by an approved correction');

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('gps_accuracy_meters', 10, 2)->nullable();
            $table->decimal('distance_meters', 12, 2)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->comment('Radius in force when recorded');
            $table->string('geofence_status', 16);
            $table->string('location_source', 16);
            $table->string('location_error')->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'recorded_at']);
            $table->index(['workplace_id', 'recorded_at']);
            $table->index(['geofence_status', 'recorded_at']);
            $table->index(['type', 'recorded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
