<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where housekeepers were: every room QR scan and app step is a check-in (no GPS indoors).
        Schema::create('location_pings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        // Why a room is urgent and by when it is needed, for example "Guest waiting at the lobby".
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('urgent_note', 200)->nullable()->after('urgent_raised_at');
            $table->dateTime('urgent_until')->nullable()->after('urgent_note');
        });

        // Damaged, missing item, needs repair or other.
        Schema::table('problem_reports', function (Blueprint $table) {
            $table->string('kind', 20)->default('damaged')->after('room_id');
        });
    }

    public function down(): void
    {
        Schema::table('problem_reports', function (Blueprint $table) {
            $table->dropColumn('kind');
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn(['urgent_note', 'urgent_until']);
        });

        Schema::dropIfExists('location_pings');
    }
};
