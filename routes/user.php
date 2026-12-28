<?php

use App\Http\Controllers\TreeController;
use App\Http\Controllers\UserDashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'permission:access user panel'])->name('user.')->group(function () {
    Route::get('dashboard', [UserDashboardController::class, 'index'])
        ->name('dashboard')
        ->middleware(['permission:view user dashboard']);
});

// Accessible from User, Expert, and Admin panels without requiring `access user panel`
Route::middleware(['auth', 'verified', 'permission:view tree map'])
    ->get('/tree-map', [TreeController::class, 'map'])
    ->name('user.map-view');
