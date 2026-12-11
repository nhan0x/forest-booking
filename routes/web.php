<?php

use App\Http\Controllers\PaymentProofController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::get('/payment-proofs/{payment}/{index}', PaymentProofController::class)
    ->whereNumber(['payment', 'index'])
    ->middleware('auth')
    ->name('payment-proofs.show');
