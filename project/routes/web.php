<?php

use App\Http\Controllers\BusStopsController;
use App\Http\Controllers\EmissionsController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function () {
    Route::get('/meta', [TripController::class, 'meta']);
    Route::get('/journeys', [TripController::class, 'journeys']);
    Route::get('/emissions', [EmissionsController::class, 'calculate']);
    Route::get('/emissions/factors', [EmissionsController::class, 'factors']);

    Route::prefix('stops')->group(function () {
        Route::get('/query', [BusStopsController::class, 'query']);
        Route::get('/{group}', [BusStopsController::class, 'show'])->whereNumber('group');
    });
    Route::prefix('trips')->group(function () {
        // Calls the paid Google Directions API on a cache miss
        Route::get('/directions/{tripId}', [TripController::class, 'directions'])
            ->whereNumber('tripId')
            ->middleware('throttle:20,1');
        Route::get('/{tripId}', [TripController::class, 'show'])->whereNumber('tripId');
    });
});

Route::get('/', [TripController::class, 'index']);
