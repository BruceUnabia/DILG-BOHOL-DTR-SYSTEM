<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outside_work_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('outside_work_record_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('path')->unique();
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outside_work_attachments');
    }
};
