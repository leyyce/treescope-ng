<?php

use App\Http\Controllers\Api\WinnowWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/winnow', WinnowWebhookController::class)
    ->name('api.webhooks.winnow');
