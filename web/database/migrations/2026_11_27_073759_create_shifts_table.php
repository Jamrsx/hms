<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('timed_in_at');
            $table->dateTime('timed_out_at')->nullable();
            $table->foreignId('timed_in_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('timed_out_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'timed_out_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
