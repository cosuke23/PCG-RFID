<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceKioskController;
use App\Http\Controllers\AttendanceSettingsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IdCardController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\PersonnelImportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StationController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});

// 'role' alone = account must still be active. 'role:a,b' = also limit to those roles.
Route::middleware(['auth', 'role'])->group(function () {
    // Admins and ID Officers start on the dashboard, Verifiers on Verify, Viewers on Personnel.
    Route::get('/', fn () => redirect()->route(auth()->user()->homeRoute()))->name('home');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    // Admin and ID Officer: add and edit personnel. Registered before {personnel} routes.
    Route::middleware('role:admin,id_officer')->group(function () {
        Route::get('personnel/import', [PersonnelImportController::class, 'create'])->name('personnel.import');
        Route::get('personnel/import/template', [PersonnelImportController::class, 'template'])->name('personnel.import.template');
        Route::post('personnel/import', [PersonnelImportController::class, 'store'])->name('personnel.import.store');
        Route::resource('personnel', PersonnelController::class)->only(['create', 'store', 'edit', 'update']);

        Route::get('personnel/{personnel}/card', [CardController::class, 'create'])->name('cards.create');
        Route::post('personnel/{personnel}/card', [CardController::class, 'store'])->name('cards.store');
        Route::post('cards/{card}/revoke', [CardController::class, 'revoke'])->name('cards.revoke');
        Route::post('cards/{card}/release', [CardController::class, 'release'])->name('cards.release');
        Route::get('id-cards/expiring', [IdCardController::class, 'expiring'])->name('idcards.expiring');

        Route::get('id-cards/print', [IdCardController::class, 'print'])->name('idcards.print');
        Route::post('id-cards/prints', [IdCardController::class, 'log'])->name('idcards.log');
        Route::get('id-cards/prints', [IdCardController::class, 'index'])->name('idcards.index');
        Route::post('id-cards/prints/{print}/spoil', [IdCardController::class, 'spoil'])->name('idcards.spoil');
        Route::get('id-cards/stock', [StockController::class, 'index'])->name('stock.index');
        Route::post('id-cards/stock', [StockController::class, 'store'])->name('stock.store');
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('reports', [ReportController::class, 'show'])->name('reports.show');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    });

    Route::middleware('role:admin,id_officer,verifier')->group(function () {
        Route::get('verify', [VerifyController::class, 'show'])->name('verify');
        Route::post('verify', [VerifyController::class, 'check'])->middleware('throttle:card-scan')->name('verify.check');
        Route::post('stations/heartbeat', [StationController::class, 'heartbeat'])->middleware('throttle:10,1')->name('stations.heartbeat');
    });
    Route::get('scans', [VerifyController::class, 'log'])->middleware('role:admin,id_officer')->name('scans.index');

    // Attendance kiosk: same roles as Verify (a guard account can run a tap station).
    Route::middleware('role:admin,id_officer,verifier')->group(function () {
        Route::get('attendance/kiosk', [AttendanceKioskController::class, 'show'])->name('attendance.kiosk');
        Route::post('attendance/tap', [AttendanceKioskController::class, 'tap'])->middleware('throttle:card-scan')->name('attendance.tap');
    });

    Route::middleware('role:admin,id_officer')->prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'daily'])->name('daily');
        Route::get('export', [AttendanceController::class, 'export'])->name('export');
        Route::get('dtr/{personnel}', [AttendanceController::class, 'dtr'])->name('dtr');
        Route::get('corrections', [AttendanceController::class, 'corrections'])->name('corrections');
        Route::post('corrections', [AttendanceController::class, 'storeCorrection'])->name('corrections.store');
        Route::get('settings', [AttendanceSettingsController::class, 'show'])->name('settings');
        Route::post('schedules', [AttendanceSettingsController::class, 'storeSchedule'])->name('schedules.store');
        Route::put('schedules/{schedule}', [AttendanceSettingsController::class, 'updateSchedule'])->name('schedules.update');
        Route::post('schedules/{schedule}/assign', [AttendanceSettingsController::class, 'assign'])->name('schedules.assign');
        Route::post('holidays', [AttendanceSettingsController::class, 'storeHoliday'])->name('holidays.store');
        Route::delete('holidays/{holiday}', [AttendanceSettingsController::class, 'destroyHoliday'])->name('holidays.destroy');
    });
    Route::post('attendance/corrections/{log}/decide', [AttendanceController::class, 'decide'])
        ->middleware('role:admin')->name('attendance.corrections.decide');

    // Every role can view.
    Route::get('personnel', [PersonnelController::class, 'index'])->name('personnel.index');
    Route::get('personnel/{personnel}', [PersonnelController::class, 'show'])->name('personnel.show');
    Route::get('personnel/{personnel}/{kind}', [PersonnelController::class, 'file'])
        ->whereIn('kind', ['photo', 'signature'])->name('personnel.file');

    Route::middleware('role:admin')->group(function () {
        Route::delete('personnel/{personnel}', [PersonnelController::class, 'destroy'])->name('personnel.destroy');
        Route::resource('users', UserController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::get('audit', AuditLogController::class)->name('audit.index');
        Route::resource('stations', StationController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::post('stations/{station}/enrol', [StationController::class, 'enrol'])->name('stations.enrol');
        Route::post('stations/{station}/unenrol', [StationController::class, 'unenrol'])->name('stations.unenrol');
    });
});
