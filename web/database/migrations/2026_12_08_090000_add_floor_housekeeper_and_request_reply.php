<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The housekeeper who looks after a floor: its daily make-up rooms and its checked-out rooms.
        Schema::table('floors', function (Blueprint $table) {
            $table->foreignId('housekeeper_id')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
        });

        // The answer to a request: a note with the confirmation, or the reason it was declined.
        Schema::table('staff_requests', function (Blueprint $table) {
            $table->text('reply')->nullable()->after('message');
        });
    }

    public function down(): void
    {
        Schema::table('staff_requests', function (Blueprint $table) {
            $table->dropColumn('reply');
        });

        Schema::table('floors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('housekeeper_id');
        });
    }
};
