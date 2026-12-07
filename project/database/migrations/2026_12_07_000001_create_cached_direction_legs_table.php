<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keyed by the two stop positions, not by trip: trip ids change between feeds,
        // and many trips share the same stretch of road
        Schema::create('cached_direction_legs', function (Blueprint $table) {
            $table->string('pair', 64)->primary(); // "lat,lon>lat,lon"
            $table->text('leg');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cached_direction_legs');
    }
};
