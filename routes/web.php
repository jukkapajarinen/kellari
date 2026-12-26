<?php

use App\Http\Controllers\CameraController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\SensorController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\StorageController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\TrashController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/storage', [StorageController::class, 'list'])->name('storage.list');
    Route::post('/storage/refresh', [StorageController::class, 'refresh'])->name('storage.refresh');
    Route::post('/storage/test', [StorageController::class, 'test'])->name('storage.test');

    Route::get('/shares', [ShareController::class, 'list'])->name('shares.list');
    Route::post('/shares', [ShareController::class, 'store'])->name('shares.store');
    Route::post('/shares/apply', [ShareController::class, 'apply'])->name('shares.apply');
    Route::patch('/shares/{share}', [ShareController::class, 'update'])->name('shares.update');
    Route::delete('/shares/{share}', [ShareController::class, 'destroy'])->name('shares.destroy');

    Route::get('/files', [FileController::class, 'show'])->name('files.show');
    Route::get('/files/download', [FileController::class, 'download'])->name('files.download');
    Route::post('/files', [FileController::class, 'upload'])->name('files.upload');
    Route::delete('/files', [FileController::class, 'cancel'])->name('files.cancel');
    Route::post('/files/new-folder', [FileController::class, 'createFolder'])->name('files.create-folder');
    Route::post('/files/rename', [FileController::class, 'rename'])->name('files.rename');
    Route::post('/files/delete', [FileController::class, 'delete'])->name('files.delete');

    Route::get('/trash', [TrashController::class, 'list'])->name('trash.list');
    Route::post('/trash/restore', [TrashController::class, 'restore'])->name('trash.restore');
    Route::delete('/trash/item', [TrashController::class, 'destroy'])->name('trash.destroy');
    Route::delete('/trash', [TrashController::class, 'empty'])->name('trash.empty');

    Route::get('/system', [SystemController::class, 'show'])->name('system.show');
    Route::post('/system/refresh', [SystemController::class, 'refresh'])->name('system.refresh');

    Route::get('/logs', [LogController::class, 'list'])->name('logs.list');

    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::middleware('module:sensors')->group(function () {
        Route::get('/sensors', [SensorController::class, 'list'])->name('sensors.list');
        Route::post('/sensors', [SensorController::class, 'store'])->name('sensors.store');
        Route::patch('/sensors/{sensor}', [SensorController::class, 'update'])->name('sensors.update');
        Route::patch('/sensors/{sensor}/move-up', [SensorController::class, 'moveUp'])->name('sensors.move-up');
        Route::patch('/sensors/{sensor}/move-down', [SensorController::class, 'moveDown'])->name('sensors.move-down');
        Route::delete('/sensors/{sensor}', [SensorController::class, 'destroy'])->name('sensors.destroy');
    });

    Route::middleware('module:cameras')->group(function () {
        Route::get('/cameras', [CameraController::class, 'list'])->name('cameras.list');
        Route::post('/cameras', [CameraController::class, 'store'])->name('cameras.store');
        Route::patch('/cameras/{camera}', [CameraController::class, 'update'])->name('cameras.update');
        Route::patch('/cameras/{camera}/move-up', [CameraController::class, 'moveUp'])->name('cameras.move-up');
        Route::patch('/cameras/{camera}/move-down', [CameraController::class, 'moveDown'])->name('cameras.move-down');
        Route::delete('/cameras/{camera}', [CameraController::class, 'destroy'])->name('cameras.destroy');
        Route::get('/cameras/{camera}/feed', [CameraController::class, 'feed'])->name('cameras.feed');
    });
});
