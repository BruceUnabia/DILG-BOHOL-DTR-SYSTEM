<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->string('actor_role', 16)->nullable()->index();
            $table->unsignedBigInteger('workplace_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex(['actor_role']);
            $table->dropIndex(['workplace_id']);
            $table->dropColumn(['actor_role', 'workplace_id']);
        });
    }
};
