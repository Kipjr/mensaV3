<?php

use App\\Http\\Controllers\\MensaWorkflowController;
use Illuminate\\Support\\Facades\\Route;

Route::get('/mensa/share/{publicId}', [MensaWorkflowController::class, 'calendar'])->name('mensa.calendar');
Route::post('/mensa/share/{publicId}/cook-request', [MensaWorkflowController::class, 'requestCook'])->name('mensa.cook.request');
Route::post('/mensa/{mensaId}/cook/{mensaUserId}/approve', [MensaWorkflowController::class, 'approveCook'])->name('mensa.cook.approve');
Route::post('/mensa/{mensaId}/cancel-workflow', [MensaWorkflowController::class, 'cancel'])->name('mensa.workflow.cancel');
Route::post('/mensa/{mensaId}/uncancel', [MensaWorkflowController::class, 'uncancel'])->name('mensa.workflow.uncancel');
Route::post('/mensa/{mensaId}/archive', [MensaWorkflowController::class, 'archive'])->name('mensa.archive');
