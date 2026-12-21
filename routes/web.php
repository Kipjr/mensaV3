<?php

namespace App\\Http\\Controllers;

use App\\Http\\Controllers\\Admin\\MensaSettingsController;
use App\\Http\\Controllers\\Auth\\LoginController as AuthLoginController;
use Illuminate\\Support\\Facades\\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| ROUTE CONTRIBUTION GUIDE
|
| Keep all browser-facing routes in this file. Organise routes by feature.
| Do not create or include separate route files for web routes.
|
| Add a route using:
|   Route::{verb}('/uri', [Controller::class, 'method'])
|       ->middleware('middleware-name')
|       ->name('feature.action');
|
| HTTP VERB
| - get(): read or display data. Never use GET for a state change.
| - post(): submit data or perform a state change.
| - put()/patch(): update a resource; delete(): remove a resource.
| - match([...]): only when one endpoint intentionally accepts multiple
|   methods, for example GET to display a form and POST to submit it.
|
| URI
| - Use a leading slash outside a prefix() group. Inside a group, use only
|   the suffix. Use lowercase, descriptive path segments.
| - Put fixed paths before broad parameter paths such as /{mensaId}.
| - Keep parameter names stable because controllers receive these values.
|
| CONTROLLER
| - Use [Controller::class, 'method']. Keep validation, authorisation,
|   database work, and business rules in controllers, policies, or services.
| - Do not put application logic in route closures.
|
| MIDDLEWARE
| - Add authentication, role checks, and throttling where required.
| - Controller middleware can add restrictions. UI link visibility is not
|   access control. Sections in this file are organisation, not protection.
|
| ROUTE NAME
| - Every route must have a unique, stable name, normally dot-separated.
| - Use route('name') in Blade and redirects instead of hard-coded URLs.
| - Preserve existing names when changing a route to avoid breaking callers.
|
| GROUPS AND VALIDATION
| - Use prefix() for shared URI segments. Use name() or middleware() only
|   when every route in the group shares that setting.
| - Check duplicate URI + HTTP method pairs and duplicate route names.
| - Check route order, parameters, Blade callers, redirects, and tests.
| - Verify changes with 'php artisan route:list' and feature tests.
|
|--------------------------------------------------------------------------
| Public pages
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/page/{page}', [HomeController::class, 'index'])->name('home.page');

/*
|--------------------------------------------------------------------------
| Statistics
|--------------------------------------------------------------------------
*/

Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics.index');
Route::get('/statistics/financial', [StatisticsController::class, 'financial'])
    ->middleware('IsOperator')
    ->name('statistics.financial');

/*
|--------------------------------------------------------------------------
| FAQ management
|--------------------------------------------------------------------------
*/

Route::get('/faq', [FaqController::class, 'view'])->name('faq');
Route::get('/faq/list', [FaqController::class, 'listFaqs'])->name('faq.list');
Route::match(['get', 'post'], '/faq/add', [FaqController::class, 'edit'])->name('faq.add');
Route::match(['get', 'post'], '/faq/edit/{id}', [FaqController::class, 'edit'])->name('faq.edit');
Route::match(['get', 'post'], '/faq/delete/{id}', [FaqController::class, 'delete'])->name('faq.delete');

/*
|--------------------------------------------------------------------------
| Authentication (Microsoft Entra)
|--------------------------------------------------------------------------
*/

Route::match(['get', 'post'], '/login', [AuthLoginController::class, 'login'])->name('login');
Route::get('/login/{token}', [AuthLoginController::class, 'loginByToken'])->middleware('throttle:5,1');
Route::post('/logout', [AuthLoginController::class, 'logout'])->name('logout');
Route::get('/auth/callback', [AuthLoginController::class, 'callback'])->name('callback');

/*
|--------------------------------------------------------------------------
| Registration confirmation and cancellation links
|--------------------------------------------------------------------------
*/

Route::match(['get', 'post'], '/signin/{code}/confirm', [ConfirmController::class, 'confirm'])
    ->middleware('throttle:10,1')
    ->name('signin.confirm');
Route::match(['get', 'post'], '/signin/{userId}/edit', [SigninController::class, 'mailSignin'])
    ->middleware('throttle:10,1')
    ->name('signin.edit');
Route::match(['get', 'post'], '/signin/{code}/signout', [ConfirmController::class, 'cancel'])
    ->middleware('throttle:10,1')
    ->name('signin.cancel');

/*
|--------------------------------------------------------------------------
| User settings
|--------------------------------------------------------------------------
*/

Route::match(['get', 'post'], '/settings', [UserSettingsController::class, 'changeSettings'])
    ->name('user.settings');

/*
|--------------------------------------------------------------------------
| Administrator settings
|--------------------------------------------------------------------------
|
| This is the consolidated settings screen with setting history and service
| updates. Do not register another handler for these same URI/method pairs.
|
*/

Route::get('/admin/mensa-settings', [MensaSettingsController::class, 'index'])
    ->name('admin.mensa-settings');
Route::post('/admin/mensa-settings', [MensaSettingsController::class, 'update'])
    ->name('admin.mensa-settings.update');

/*
|--------------------------------------------------------------------------
| Mensa routes
|--------------------------------------------------------------------------
|
| Fixed and public paths come before parameterised Mensa paths. The prefix
| is shared; route names stay explicit to preserve existing callers.
|
*/

Route::prefix('mensa')->group(function () {
    /*
    |--------------------------------------------------------------------------
    | Public Mensa pages and calendar
    |--------------------------------------------------------------------------
    */

    Route::get('/public/{publicId}', [MensaWorkflowController::class, 'showPublic'])->name('mensa.public');
    Route::get('/date/{date}', [MensaWorkflowController::class, 'byDate'])->name('mensa.date');
    Route::get('/share/{publicId}', [MensaWorkflowController::class, 'calendar'])->name('mensa.calendar');

    /*
    |--------------------------------------------------------------------------
    | Cook request and approval workflow
    |--------------------------------------------------------------------------
    */

    Route::post('/share/{publicId}/cook-request', [MensaWorkflowController::class, 'requestCook'])->name('mensa.cook.request');
    Route::match(['get', 'post'], '/{mensaId}/cook-edit', [MensaWorkflowController::class, 'editAsCook'])->name('mensa.cook.edit');
    Route::post('/{mensaId}/cook-confirm', [MensaWorkflowController::class, 'confirmCook'])->name('mensa.cook.confirm');
    Route::post('/{mensaId}/cook/{mensaUserId}/approve', [MensaWorkflowController::class, 'approveCook'])->name('mensa.cook.approve');

    /*
    |--------------------------------------------------------------------------
    | Mensa lifecycle
    |--------------------------------------------------------------------------
    */

    Route::post('/{mensaId}/cancel-workflow', [MensaWorkflowController::class, 'cancel'])->name('mensa.workflow.cancel');
    Route::post('/{mensaId}/uncancel', [MensaWorkflowController::class, 'uncancel'])->name('mensa.workflow.uncancel');
    Route::post('/{mensaId}/archive', [MensaWorkflowController::class, 'archive'])->name('mensa.archive');

    /*
    |--------------------------------------------------------------------------
    | Mensa creation and editing
    |--------------------------------------------------------------------------
    */

    Route::match(['get', 'post'], '/create', [MensaAdminController::class, 'edit'])->name('mensa.create');
    Route::match(['get', 'post'], '/{mensaId}/edit', [MensaCookController::class, 'edit'])->name('mensa.edit');

    /*
    |--------------------------------------------------------------------------
    | Mensa overview and registrations
    |--------------------------------------------------------------------------
    */

    Route::get('/{mensaId}/my-signups', [MensaWorkflowController::class, 'mySignups'])->name('mensa.my-signups');
    Route::get('/{mensaId}', [MensaCookController::class, 'showOverview'])->name('mensa.overview');
    Route::get('/{mensaId}/signins', [MensaCookController::class, 'showSignins'])->name('mensa.signins');

    /*
    |--------------------------------------------------------------------------
    | Registration management
    |--------------------------------------------------------------------------
    */

    Route::post('/search', [MensaAdminController::class, 'requestUserLookup'])->name('mensa.searchusers');
    Route::post('/{mensaId}/togglepaid', [MensaAdminController::class, 'togglePaid'])->name('mensa.togglepaid');
    Route::match(['get', 'post'], '/{mensaId}/signin/new', [MensaAdminController::class, 'newSignin'])->name('mensa.newsignin');
    Route::match(['get', 'post'], '/{mensaId}/signin/{userId}/bulk', [MensaAdminController::class, 'bulkSignin'])->name('mensa.newsignin.bulk');
    Route::match(['get', 'post'], '/{mensaId}/signin/{userId}/edit', [SigninController::class, 'editSignin'])->name('mensa.editsignin');
    Route::match(['get', 'post'], '/{mensaId}/signin/{userId}/delete', [MensaAdminController::class, 'removeSignin'])->name('mensa.removesignin');
    Route::match(['get', 'post'], '/{mensaId}/signin/{userId?}', [SigninController::class, 'newSignin'])
        ->middleware('throttle:10,1')
        ->name('signin');
    Route::post('/{mensaId}/signout', [SigninController::class, 'signout'])->name('signout');

    /*
    |--------------------------------------------------------------------------
    | Mensa operations and audit information
    |--------------------------------------------------------------------------
    */

    Route::match(['get', 'post'], '/{mensaId}/printstate/preview', [MensaAdminController::class, 'printStatePreview'])->name('mensa.printstate.preview');
    Route::match(['get', 'post'], '/{mensaId}/printstate', [MensaAdminController::class, 'printState'])->name('mensa.printstate');
    Route::get('/{mensaId}/logs', [MensaAdminController::class, 'showLogs'])->name('mensa.logs');
    Route::post('/{mensaId}/close', [MensaAdminController::class, 'closeMensa'])->name('mensa.close');
    Route::match(['get', 'post'], '/{mensaId}/reopen', [MensaAdminController::class, 'openMensa'])->name('mensa.open');
    Route::match(['get', 'post'], '/{mensaId}/cancel', [MensaCookController::class, 'cancelMensa'])->name('mensa.cancel');
});

/*
|--------------------------------------------------------------------------
| Debug-only mail previews
|--------------------------------------------------------------------------
|
| These routes are registered only when APP_DEBUG is enabled. Never enable
| debug mode in a production environment.
|
*/

if (config('app.debug', false)) {
    Route::get('/mailexample/1', function () {
        $mensaUser = \\App\\Models\\MensaUser::where('is_intro', '0')->latest()->firstOrFail();

        return new \\App\\Mail\\SigninConformation($mensaUser);
    });

    Route::get('/mailexample/2', function () {
        $mensaUser = \\App\\Models\\MensaUser::where('is_intro', '0')->latest()->firstOrFail();

        return new \\App\\Mail\\SigninConfirmed($mensaUser);
    });

    Route::get('/mailexample/3', function () {
        $mensaUser = \\App\\Models\\MensaUser::where('is_intro', '0')->latest()->firstOrFail();

        return new \\App\\Mail\\SigninCancelled($mensaUser);
    });

    Route::get('/mailexample/4', function () {
        $mensaUser = \\App\\Models\\MensaUser::where('is_intro', '0')->latest()->firstOrFail();

        return new \\App\\Mail\\MensaCancelled($mensaUser);
    });
}
