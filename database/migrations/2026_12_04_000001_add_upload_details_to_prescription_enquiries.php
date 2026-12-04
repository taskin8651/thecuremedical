<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('prescription_enquiries', function (Blueprint $table) {
            $table->string('upload_type', 20)->nullable();
            $table->string('location_area', 200)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prescription_enquiries', function (Blueprint $table) {
            $table->dropColumn(['upload_type', 'location_area', 'latitude', 'longitude']);
        });
    }
};
