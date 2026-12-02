<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CleaningController;
use App\Http\Controllers\Api\DeviceSetupController;
use App\Http\Controllers\Api\ShiftController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::post('device/setup', DeviceSetupController::class)
        ->middleware('throttle:device-setup')
        ->name('device.setup');

    Route::middleware('device')->group(function () {
        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:mobile-login')
            ->name('login');

        Route::middleware(['auth:sanctum', 'mobile'])->group(function () {
            Route::get('me', [AuthController::class, 'me'])->name('me');
            Route::post('password', [AuthController::class, 'changePassword'])
                ->middleware('throttle:6,1')
                ->name('password');
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::post('shift/time-in', [ShiftController::class, 'timeIn'])->name('shift.time-in');
            Route::post('shift/time-out', [ShiftController::class, 'timeOut'])->name('shift.time-out');

            Route::get('rooms', [CleaningController::class, 'index'])->name('rooms.index');
            Route::post('rooms/scan', [CleaningController::class, 'scan'])->name('rooms.scan');
            Route::post('tasks/{task}/photos', [CleaningController::class, 'photo'])->middleware('throttle:60,1')->name('tasks.photos');
            Route::post('tasks/{task}/start', [CleaningController::class, 'start'])->name('tasks.start');
            Route::post('tasks/{task}/finish', [CleaningController::class, 'finish'])->name('tasks.finish');
            Route::post('tasks/{task}/refuse', [CleaningController::class, 'refuse'])->name('tasks.refuse');
        });
    });
});
