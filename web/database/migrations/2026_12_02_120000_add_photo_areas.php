<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_settings', function (Blueprint $table) {
            $table->text('photo_areas')->nullable();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->text('photo_areas')->nullable();
        });

        Schema::table('cleaning_photos', function (Blueprint $table) {
            $table->string('area', 40)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('cleaning_photos', function (Blueprint $table) {
            $table->dropColumn('area');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('photo_areas');
        });

        Schema::table('hotel_settings', function (Blueprint $table) {
            $table->dropColumn('photo_areas');
        });
    }
};
