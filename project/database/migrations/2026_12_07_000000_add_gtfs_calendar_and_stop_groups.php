<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per real-world stop: the feed has a separate record for each side of the road
        Schema::create('bus_stop_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->string('search_name')->index();
            $table->text('search_text');
            $table->string('hint', 500)->default('');
            $table->double('lat');
            $table->double('lon');
        });

        Schema::create('bus_calendars', function (Blueprint $table) {
            $table->integer('service_id')->primary();
            foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
                $table->boolean($day);
            }
            $table->date('start_date');
            $table->date('end_date');
        });

        Schema::create('bus_calendar_dates', function (Blueprint $table) {
            $table->integer('service_id');
            $table->date('date');
            $table->tinyInteger('exception_type');
            $table->index(['date', 'service_id']);
        });

        // One encoded polyline per shape instead of millions of point rows
        Schema::create('bus_shape_lines', function (Blueprint $table) {
            $table->integer('shape_id')->primary();
            $table->mediumText('polyline');
        });

        Schema::table('bus_stops', function (Blueprint $table) {
            $table->integer('group_id')->nullable()->index();
        });

        Schema::table('bus_trips', function (Blueprint $table) {
            $table->index('route_id');
            $table->index('service_id');
        });

        Schema::table('bus_stop_times', function (Blueprint $table) {
            // Seconds after the service day's midnight; may exceed 86400
            $table->integer('arrival_seconds')->nullable();
            $table->integer('departure_seconds')->nullable();
            $table->tinyInteger('pickup_type')->default(0);
            $table->tinyInteger('drop_off_type')->default(0);
            $table->index('stop_id');
            $table->index(['trip_id', 'stop_sequence']);
        });
    }

    public function down(): void
    {
        Schema::table('bus_stop_times', function (Blueprint $table) {
            $table->dropIndex(['stop_id']);
            $table->dropIndex(['trip_id', 'stop_sequence']);
            $table->dropColumn(['arrival_seconds', 'departure_seconds', 'pickup_type', 'drop_off_type']);
        });
        Schema::table('bus_trips', function (Blueprint $table) {
            $table->dropIndex(['route_id']);
            $table->dropIndex(['service_id']);
        });
        Schema::table('bus_stops', function (Blueprint $table) {
            $table->dropIndex(['group_id']);
            $table->dropColumn('group_id');
        });
        Schema::dropIfExists('bus_shape_lines');
        Schema::dropIfExists('bus_calendar_dates');
        Schema::dropIfExists('bus_calendars');
        Schema::dropIfExists('bus_stop_groups');
    }
};
