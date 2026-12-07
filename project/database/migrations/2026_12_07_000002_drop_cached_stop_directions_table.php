<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Replaced by cached_direction_legs; nothing reads it and its rows never expired
        Schema::dropIfExists('cached_stop_directions');
    }

    public function down(): void
    {
        Schema::create('cached_stop_directions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->nullable();
            $table->foreignId('from_stop_id')->nullable();
            $table->foreignId('to_stop_id')->nullable();
            $table->text('response')->default('{}');
            $table->timestamps();
        });
    }
};
