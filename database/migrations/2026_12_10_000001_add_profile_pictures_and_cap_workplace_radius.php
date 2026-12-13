<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('profile_picture_path')->nullable();
        });

        DB::table('workplaces')->where('geofence_radius_meters', '>', 150)->update([
            'geofence_radius_meters' => 150,
            'max_gps_accuracy_meters' => 50,
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('profile_picture_path');
        });
    }
};
