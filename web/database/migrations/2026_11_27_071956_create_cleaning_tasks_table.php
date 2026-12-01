<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cleaning_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->string('status');
            $table->foreignId('housekeeper_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('assigned_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('eta_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('inspected_at')->nullable();
            $table->text('send_back_note')->nullable();
            $table->dateTime('refused_at')->nullable();
            $table->timestamps();

            $table->index(['room_id', 'status']);
            $table->index(['housekeeper_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cleaning_tasks');
    }
};
