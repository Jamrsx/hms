<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('setup_code_hash', 64)->nullable()->unique();
            $table->timestamp('setup_code_expires_at')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->foreignId('timed_in_device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->foreignId('timed_out_device_id')->nullable()->constrained('devices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('timed_in_device_id');
            $table->dropConstrainedForeignId('timed_out_device_id');
        });

        Schema::dropIfExists('devices');
    }
};
