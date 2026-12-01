<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The record log lists newest first and filters by event or on-behalf-of person. Room, actor and subject
     * filters already have indexes.
     */
    public function up(): void
    {
        Schema::table('status_records', function (Blueprint $table) {
            $table->index('created_at');
            $table->index(['event', 'created_at']);
            $table->index(['on_behalf_of_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('status_records', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['event', 'created_at']);
            $table->dropIndex(['on_behalf_of_id', 'created_at']);
        });
    }
};
