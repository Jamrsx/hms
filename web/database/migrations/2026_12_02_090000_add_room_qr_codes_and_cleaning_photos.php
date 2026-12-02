<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('qr_code', 32)->nullable()->unique()->after('number');
        });

        // Rooms that already exist get their fixed QR code now; new rooms get one when they are created.
        DB::table('rooms')->whereNull('qr_code')->orderBy('id')->each(function (object $room) {
            DB::table('rooms')->where('id', $room->id)->update(['qr_code' => Str::lower(Str::random(24))]);
        });

        Schema::create('cleaning_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_task_id')->constrained()->cascadeOnDelete();
            $table->string('kind'); // before or after
            $table->string('path');
            $table->foreignId('taken_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['cleaning_task_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cleaning_photos');

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropUnique(['qr_code']);
            $table->dropColumn('qr_code');
        });
    }
};
