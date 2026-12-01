<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('floor_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('ready')->index();
            $table->foreignId('current_housekeeper_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('eta_at')->nullable();
            $table->boolean('is_urgent')->default(false);
            $table->foreignId('urgent_raised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('urgent_raised_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
