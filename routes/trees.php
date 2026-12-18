<?php

use App\Http\Controllers\TreeController;
use App\Http\Controllers\TreeMeasurementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('trees')->name('trees.')->group(function () {
    Route::get('/create', [TreeController::class, 'create'])->name('create')->middleware(['permission:create tree']);
    Route::post('/', [TreeController::class, 'store'])->name('store')->middleware(['permission:create tree']);
    Route::get('/{tree}', [TreeController::class, 'show'])->name('show')->middleware(['permission:view validated tree|view unvalidated tree']);

    // Tree Measurements routes
    Route::get('/{tree}/measurements/create', [TreeMeasurementController::class, 'create'])->name('measurements.create')->middleware(['permission:create measurement']);
    Route::post('/{tree}/measurements', [TreeMeasurementController::class, 'store'])->name('measurements.store')->middleware(['permission:create measurement']);
    Route::patch('/{tree}/measurements/{treeMeasurement}/withdraw', [TreeMeasurementController::class, 'withdraw'])
        ->scopeBindings()
        ->name('measurements.withdraw');
    Route::patch('/{tree}/measurements/{treeMeasurement}/override', [TreeMeasurementController::class, 'override'])
        ->scopeBindings()
        ->name('measurements.override');
    Route::get('/{tree}/measurements/{treeMeasurement}/audit', [TreeMeasurementController::class, 'audit'])
        ->scopeBindings()
        ->name('measurements.audit');
});
