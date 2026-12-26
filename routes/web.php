<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\MileageRecordController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/vehicles');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::get('/auth/redirect', [AuthController::class, 'redirect'])->name('oidc.redirect');
    Route::get('/auth/callback', [AuthController::class, 'callback'])->name('oidc.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
    Route::post('/vehicles', [VehicleController::class, 'store'])->middleware('throttle:20,1')->name('vehicles.store');

    Route::middleware('can:manage,vehicle')->scopeBindings()->prefix('/vehicles/{vehicle}')->group(function () {
        Route::get('/', [VehicleController::class, 'show'])->name('vehicles.show');
        Route::patch('/', [VehicleController::class, 'update'])->name('vehicles.update');
        Route::delete('/', [VehicleController::class, 'destroy'])->name('vehicles.destroy');
        Route::post('/mileage', [MileageRecordController::class, 'store'])->name('mileage.store');
        Route::delete('/mileage/{mileageRecord}', [MileageRecordController::class, 'destroy'])->name('mileage.destroy');
    });
});
