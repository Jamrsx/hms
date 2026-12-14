<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DownloadAppController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route(Auth::check() ? 'dashboard' : 'login'))->name('home');

Route::get('download-app', DownloadAppController::class)->name('app.download');

Route::middleware(['auth', 'role:front_office,supervisor'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/hms.php';
