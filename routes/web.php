<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Auth\InviteController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeletedServiceController;
use App\Http\Controllers\DepartmentTargetController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PhoneScanController;
use App\Http\Controllers\ReferenceDataController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SchoolYearController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TargetController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UserController;
use App\Services\ReferenceTypes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing');
Route::view('/terms', 'terms')->name('terms');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::post('/login/demo/{user}', [LoginController::class, 'demo'])->name('login.demo');
});

Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

// The phone is not signed in: the link's token is the key (hashed, single device, time-limited).
Route::middleware('throttle:120,1')->prefix('scan/{token}')->group(function () {
    Route::get('/', [PhoneScanController::class, 'show'])->name('scan.phone');
    Route::post('/pages', [PhoneScanController::class, 'store'])->name('scan.pages.store');
    Route::delete('/pages/{pageId}', [PhoneScanController::class, 'destroy'])->name('scan.pages.destroy');
    Route::post('/finish', [PhoneScanController::class, 'finish'])->name('scan.finish');
});

Route::middleware('signed')->group(function () {
    Route::get('/invites/{user}', [InviteController::class, 'show'])->name('invites.show');
    Route::post('/invites/{user}', [InviteController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    // Asked every few minutes by an open record form, so a long narrative is not lost to an expired session.
    Route::get('/keep-alive', fn () => response()->noContent())->name('keep_alive');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/map', [MapController::class, 'index'])->name('map.index');
    Route::get('/map/data', [MapController::class, 'data'])->name('map.data');
    Route::post('/notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');

    Route::resource('users', UserController::class)->except(['show', 'destroy']);
    Route::patch('/users/{user}/active', [UserController::class, 'setActive'])->name('users.active');
    Route::post('/users/{user}/link', [UserController::class, 'makeLink'])->name('users.link');

    Route::get('/settings', [ReferenceDataController::class, 'index'])->name('settings.index');
    Route::get('/settings/{type}', [ReferenceDataController::class, 'list'])->name('settings.list')->where('type', ReferenceTypes::pattern());
    // Campuses can only be renamed: adding and hiding are not routes for them.
    Route::post('/settings/{type}', [ReferenceDataController::class, 'store'])->name('settings.store')->where('type', ReferenceTypes::EDITABLE_PATTERN);
    Route::patch('/settings/{type}/{item}', [ReferenceDataController::class, 'update'])->name('settings.update')
        ->where(['type' => ReferenceTypes::pattern(), 'item' => '[0-9]+']);
    Route::patch('/settings/{type}/{item}/hidden', [ReferenceDataController::class, 'hide'])->name('settings.hide')
        ->where(['type' => ReferenceTypes::EDITABLE_PATTERN, 'item' => '[0-9]+']);

    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    Route::middleware('can:manage_targets')->group(function () {
        Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
        Route::put('/targets/{schoolYear}', [TargetController::class, 'update'])->name('targets.update');
        Route::post('/school_years', [SchoolYearController::class, 'store'])->name('school_years.store');
        Route::patch('/school_years/{schoolYear}', [SchoolYearController::class, 'update'])->name('school_years.update');
        Route::delete('/school_years/{schoolYear}', [SchoolYearController::class, 'destroy'])->name('school_years.destroy');
    });

    Route::get('/campuses', [TrackingController::class, 'index'])->name('tracking.index');
    Route::get('/campuses/{campus}', [TrackingController::class, 'campus'])->name('tracking.campus');
    // Scoped: a department of another campus is a 404.
    Route::get('/campuses/{campus}/departments/{department}', [TrackingController::class, 'department'])
        ->name('tracking.department')->scopeBindings();

    // CampusPolicy decides who sees the page and who may save: the whole campus's staff and the President may look.
    Route::get('/campuses/{campus}/targets', [DepartmentTargetController::class, 'edit'])->name('department_targets.edit');
    Route::put('/campuses/{campus}/targets/{schoolYear}', [DepartmentTargetController::class, 'update'])->name('department_targets.update');

    // {service} resolves through the draft scope: another campus's draft is a 404.
    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('/services/create', [ServiceController::class, 'create'])->name('services.create');
    Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
    // An old notification or bookmark of a deleted record: the President goes to the deleted record, everyone else gets a 404.
    Route::get('/services/{service}', [ServiceController::class, 'show'])->name('services.show')
        ->missing(fn (Request $request) => DeletedServiceController::instead($request));
    Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])->name('services.edit');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');
    Route::post('/services/{service}/publish', [ServiceController::class, 'publish'])->name('services.publish');
    Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('services.discard');
    Route::delete('/services/{service}/delete', [ServiceController::class, 'delete'])->name('services.delete');

    Route::get('/deleted_services', [DeletedServiceController::class, 'index'])->name('deleted_services.index');
    Route::get('/deleted_services/{service}', [DeletedServiceController::class, 'show'])->withTrashed()->name('deleted_services.show');

    Route::post('/scans', [ScanController::class, 'store'])->middleware('throttle:20,1')->name('scans.store');
    Route::get('/scans/{scanSession}', [ScanController::class, 'show'])->name('scans.show');
    Route::delete('/scans/{scanSession}', [ScanController::class, 'destroy'])->name('scans.destroy');

    Route::get('/exports/consolidated', [ExportController::class, 'consolidated'])->name('exports.consolidated');
    Route::get('/exports/consolidated.csv', [ExportController::class, 'consolidatedCsv'])->name('exports.consolidated.csv');
    Route::get('/services/{service}/export', [ExportController::class, 'service'])->name('exports.service');
    Route::get('/services/{service}/export.csv', [ExportController::class, 'serviceCsv'])->name('exports.service.csv');

    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('/documents/{document}/view', [DocumentController::class, 'view'])->name('documents.view');
    Route::get('/documents/{document}/content', [DocumentController::class, 'content'])->name('documents.content');
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
});
