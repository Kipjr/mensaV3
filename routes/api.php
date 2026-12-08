<?php

use App\\Http\\Controllers\\Api\\V1\\FaqController;
use App\\Http\\Controllers\\Api\\V1\\MensaController;
use App\\Http\\Controllers\\Api\\V1\\MensaRegistrationController;
use App\\Http\\Controllers\\Api\\V1\\PaymentController;
use App\\Http\\Controllers\\Api\\V1\\UserController;
use Illuminate\\Support\\Facades\\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/user', [UserController::class, 'show'])->middleware('auth:sanctum')->name('user');

    Route::get('/faqs', [FaqController::class, 'index'])->name('faqs.index');
    Route::middleware(['auth:sanctum', 'admin'])->group(function () {
        Route::post('/faqs', [FaqController::class, 'store'])->name('faqs.store');
        Route::put('/faqs/{faq}', [FaqController::class, 'update'])->name('faqs.update');
        Route::delete('/faqs/{faq}', [FaqController::class, 'destroy'])->name('faqs.destroy');
    });

    Route::get('/mensae', [MensaController::class, 'index'])->name('mensae.index');
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/mensae/{mensa}', [MensaController::class, 'show'])->name('mensae.show');
        Route::get('/mensae/{mensa}/registrations', [MensaRegistrationController::class, 'index'])->name('mensae.registrations.index');
        Route::patch('/mensae/{mensa}/registrations/{registration}/payment', [PaymentController::class, 'toggle'])->middleware('operator')->name('mensae.registrations.payment');
    });
});
