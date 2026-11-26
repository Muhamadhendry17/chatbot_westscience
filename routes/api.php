<?php

use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhook/whatsapp/{secret}', WebhookController::class)
    ->middleware('throttle:300,1')
    ->name('webhook.whatsapp');
