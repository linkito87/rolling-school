<?php

use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

/* Webhook de Stripe: sin sesión ni CSRF; se autentica con la firma. */
Route::post('/stripe/webhook', [PublicController::class, 'webhook']);
