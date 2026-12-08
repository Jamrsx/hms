<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\CleaningPhotoController;
use App\Http\Controllers\CleaningTaskController;
use App\Http\Controllers\HousekeepingController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProblemPhotoController;
use App\Http\Controllers\ProblemReportController;
use App\Http\Controllers\RoomActionController;
use App\Http\Controllers\RoomBoardController;
use App\Http\Controllers\Setup\CategoryController;
use App\Http\Controllers\Setup\DeviceController;
use App\Http\Controllers\Setup\FloorController;
use App\Http\Controllers\Setup\HotelSettingController;
use App\Http\Controllers\Setup\RoomController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffRequestController;
use App\Http\Controllers\StatusRecordController;
use App\Http\Controllers\TeamBoardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('change-password', [ForcePasswordChangeController::class, 'edit'])->name('password.change');
    Route::put('change-password', [ForcePasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.change.update');
});

Route::middleware(['auth', 'role:supervisor'])->get('team', [TeamBoardController::class, 'index'])->name('team.index');

Route::middleware(['auth', 'role:front_office,supervisor'])->get('inspections', [InspectionController::class, 'index'])->name('inspections.index');

Route::middleware(['auth', 'role:front_office,supervisor'])->get('cleaning-photos/{photo}', CleaningPhotoController::class)->name('cleaning-photos.show');
Route::middleware(['auth', 'role:front_office,supervisor'])->get('problem-photos/{photo}', ProblemPhotoController::class)->name('problem-photos.show');

Route::middleware(['auth', 'role:front_office,supervisor'])->get('records', [StatusRecordController::class, 'index'])->name('records.index');
Route::middleware(['auth', 'role:front_office,supervisor'])->get('records/export', [StatusRecordController::class, 'export'])->name('records.export');

Route::middleware(['auth', 'role:front_office,supervisor'])->get('locations', [LocationController::class, 'index'])->name('locations.index');

Route::middleware(['auth', 'role:front_office'])->get('housekeeping', [HousekeepingController::class, 'index'])->name('housekeeping.index');

Route::middleware(['auth', 'role:front_office'])->prefix('setup')->name('setup.')->group(function () {
    Route::resource('floors', FloorController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('rooms/qr-codes', [RoomController::class, 'qrCodes'])->name('rooms.qr-codes');
    Route::resource('rooms', RoomController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::post('devices/{device}/code', [DeviceController::class, 'code'])->name('devices.code');
    Route::post('devices/{device}/block', [DeviceController::class, 'block'])->name('devices.block');
    Route::get('hotel', [HotelSettingController::class, 'edit'])->name('hotel.edit');
    Route::put('hotel', [HotelSettingController::class, 'update'])->name('hotel.update');
});

Route::middleware(['auth', 'role:front_office,supervisor'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [StaffController::class, 'index'])->name('index');
    Route::post('/', [StaffController::class, 'store'])->name('store');
    Route::post('move', [StaffController::class, 'move'])->name('move');
    Route::put('{user}', [StaffController::class, 'update'])->name('update');
    Route::post('{user}/deactivate', [StaffController::class, 'deactivate'])->name('deactivate');
    Route::post('{user}/reactivate', [StaffController::class, 'reactivate'])->name('reactivate');
    Route::post('{user}/reset-password', [StaffController::class, 'resetPassword'])->name('reset-password');
});

Route::middleware(['auth'])->prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
    Route::post('read-all', 'readAll')->name('read-all');
    Route::post('{id}/read', 'read')->name('read');
});

Route::middleware(['auth'])->prefix('shifts')->name('shifts.')->group(function () {
    Route::post('time-in', [ShiftController::class, 'timeIn'])->name('time-in');
    Route::post('time-out', [ShiftController::class, 'timeOut'])->name('time-out');
});

Route::middleware(['auth', 'role:front_office,supervisor'])->get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');

Route::middleware(['auth', 'role:front_office,supervisor'])->group(function () {
    Route::get('rooms', [RoomBoardController::class, 'index'])->name('rooms.index');
    Route::post('rooms', [RoomBoardController::class, 'store'])->name('rooms.store');
    Route::put('rooms/{room}', [RoomBoardController::class, 'update'])->name('rooms.update');

    Route::prefix('rooms')->name('rooms.')->controller(RoomActionController::class)->group(function () {
        Route::post('assign', 'assign')->name('assign');
        Route::post('{room}/occupied', 'occupied')->name('occupied');
        Route::post('{room}/checked-out', 'checkedOut')->name('checked-out');
        Route::post('{room}/urgent', 'urgent')->name('urgent');
        Route::post('{room}/out-of-order', 'setOutOfOrder')->name('out-of-order.set');
        Route::post('{room}/out-of-order/clear', 'clearOutOfOrder')->name('out-of-order.clear');
        Route::post('{room}/unassign', 'unassign')->name('unassign');
    });

    Route::prefix('tasks/{task}')->name('tasks.')->controller(CleaningTaskController::class)->group(function () {
        Route::post('approve', 'approve')->name('approve');
        Route::post('send-back', 'sendBack')->name('send-back');
        Route::post('start', 'start')->name('start');
        Route::post('eta', 'eta')->name('eta');
        Route::post('finish', 'finish')->name('finish');
        Route::post('refuse', 'refuse')->name('refuse');
    });

    Route::prefix('problems')->name('problems.')->controller(ProblemReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('{report}/resolve', 'resolve')->name('resolve');
        Route::post('{report}/out-of-order', 'outOfOrder')->name('out-of-order');
    });

    Route::prefix('requests')->name('requests.')->controller(StaffRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('{staffRequest}/confirm', 'confirm')->name('confirm');
        Route::post('{staffRequest}/decline', 'decline')->name('decline');
        Route::post('{staffRequest}/complete', 'complete')->name('complete');
    });
});
