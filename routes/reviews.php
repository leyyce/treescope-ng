<?php

use App\Http\Controllers\ReviewQueueController;
use App\Http\Controllers\ReviewVoteController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('reviews')->name('reviews.')->group(function () {
    Route::get('/', [ReviewQueueController::class, 'index'])->name('index');
    Route::post('/{submissionId}/votes', [ReviewVoteController::class, 'store'])
        ->middleware(['permission:validate measurement'])
        ->whereUuid('submissionId')
        ->name('votes.store');
});
