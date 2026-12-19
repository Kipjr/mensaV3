<?php

use App\Http\Controllers\MensaWorkflowController;
use App\Http\Controllers\MensaSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/mensa/public/{publicId}', [MensaWorkflowController::class, 'showPublic'])->name('mensa.public');
Route::get('/mensa/date/{date}', [MensaWorkflowController::class, 'byDate'])->name('mensa.date');
Route::get('/mensa/{mensaId}/my-signups', [MensaWorkflowController::class, 'mySignups'])->name('mensa.my-signups');
Route::get('/mensa/share/{publicId}', [MensaWorkflowController::class, 'calendar'])->name('mensa.calendar');
Route::match(['get', 'post'], '/mensa/{mensaId}/cook-edit', [MensaWorkflowController::class, 'editAsCook'])->name('mensa.cook.edit');
Route::post('/mensa/{mensaId}/cook-confirm', [MensaWorkflowController::class, 'confirmCook'])->name('mensa.cook.confirm');
Route::post('/mensa/share/{publicId}/cook-request', [MensaWorkflowController::class, 'requestCook'])->name('mensa.cook.request');
Route::post('/mensa/{mensaId}/cook/{mensaUserId}/approve', [MensaWorkflowController::class, 'approveCook'])->name('mensa.cook.approve');
Route::post('/mensa/{mensaId}/cancel-workflow', [MensaWorkflowController::class, 'cancel'])->name('mensa.workflow.cancel');
Route::post('/mensa/{mensaId}/uncancel', [MensaWorkflowController::class, 'uncancel'])->name('mensa.workflow.uncancel');
Route::post('/mensa/{mensaId}/archive', [MensaWorkflowController::class, 'archive'])->name('mensa.archive');

Route::get('/admin/mensa-settings', [MensaSettingsController::class, 'edit'])->name('mensa.settings');
Route::post('/admin/mensa-settings', [MensaSettingsController::class, 'update'])->name('mensa.settings.update');
