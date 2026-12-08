<?php

use App\\Http\\Controllers\\Api\\V1\\ConfirmationController;
use App\\Http\\Controllers\\Api\\V1\\FaqController;
use App\\Http\\Controllers\\Api\\V1\\MensaController;
use App\\Http\\Controllers\\Api\\V1\\MensaManagementController;
use App\\Http\\Controllers\\Api\\V1\\MensaRegistrationController;
use App\\Http\\Controllers\\Api\\V1\\PaymentController;
use App\\Http\\Controllers\\Api\\V1\\RegistrationController;
use App\\Http\\Controllers\\Api\\V1\\UserLookupController;
use App\\Http\\Controllers\\Api\\V1\\UserController;
use App\\Http\\Controllers\\Api\\V1\\UserSettingsController;
use Illuminate\\Support\\Facades\\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/user', [UserController::class, 'show'])->middleware('auth:sanctum')->name('user');
    Route::patch('/user/settings', [UserSettingsController::class, 'update'])->middleware('auth:sanctum')->name('user.settings');

    Route::get('/faqs', [FaqController::class, 'index'])->name('faqs.index');
    Route::middleware(['auth:sanctum', 'admin'])->group(function () {
        Route::post('/faqs', [FaqController::class, 'store'])->name('faqs.store');
        Route::put('/faqs/{faq}', [FaqController::class, 'update'])->name('faqs.update');
        Route::delete('/faqs/{faq}', [FaqController::class, 'destroy'])->name('faqs.destroy');
    });

    Route::get('/mensae', [MensaController::class, 'index'])->name('mensae.index');

    Route::get('/registration-links/{code}', [ConfirmationController::class, 'show'])
        ->where('code', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('registration-links.show');
    Route::post('/registration-links/{code}/confirm', [ConfirmationController::class, 'confirm'])
        ->where('code', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('registration-links.confirm');
    Route::post('/registration-links/{code}/cancel', [ConfirmationController::class, 'cancel'])
        ->where('code', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('registration-links.cancel');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/mensae/user-search', [UserLookupController::class, 'search'])->middleware('operator')->name('mensae.user-search');
        Route::get('/mensae/{mensa}', [MensaController::class, 'show'])->name('mensae.show');
        Route::get('/mensae/{mensa}/registrations', [MensaRegistrationController::class, 'index'])->name('mensae.registrations.index');
        Route::post('/mensae/{mensa}/registrations', [RegistrationController::class, 'store'])->name('mensae.registrations.store');
        Route::post('/mensae/{mensa}/registrations/invitations', [RegistrationController::class, 'inviteAttendee'])->name('mensae.registrations.invitations.store');
        Route::post('/mensae/{mensa}/registrations/attendees', [RegistrationController::class, 'storeAttendee'])->middleware('operator')->name('mensae.registrations.attendees.store');
        Route::post('/mensae/{mensa}/registrations/{registration}/introductions', [RegistrationController::class, 'storeIntroductions'])->middleware('operator')->name('mensae.registrations.introductions.store');
        Route::patch('/mensae/{mensa}/registrations/{registration}', [RegistrationController::class, 'update'])->name('mensae.registrations.update');
        Route::delete('/mensae/{mensa}/registrations/{registration}', [RegistrationController::class, 'destroy'])->name('mensae.registrations.destroy');
        Route::patch('/mensae/{mensa}/registrations/{registration}/payment', [PaymentController::class, 'toggle'])->middleware('operator')->name('mensae.registrations.payment');

        Route::post('/mensae', [MensaManagementController::class, 'store'])->middleware('admin')->name('mensae.store');
        Route::put('/mensae/{mensa}', [MensaManagementController::class, 'update'])->middleware('operator')->name('mensae.update');
        Route::post('/mensae/{mensa}/close', [MensaManagementController::class, 'close'])->middleware('admin')->name('mensae.close');
        Route::post('/mensae/{mensa}/reopen', [MensaManagementController::class, 'reopen'])->middleware('admin')->name('mensae.reopen');
        Route::post('/mensae/{mensa}/cancel', [MensaManagementController::class, 'cancel'])->middleware('operator')->name('mensae.cancel');
        Route::post('/mensae/{mensa}/print-state', [MensaManagementController::class, 'printState'])->middleware('admin')->name('mensae.print-state');
        Route::get('/mensae/{mensa}/logs', [MensaManagementController::class, 'logs'])->middleware('admin')->name('mensae.logs');
    });
});
