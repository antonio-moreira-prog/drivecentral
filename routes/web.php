<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Drive\AccountController;
use App\Http\Controllers\Drive\FileController;
use App\Http\Controllers\Drive\FolderController;
use App\Http\Controllers\Drive\SearchController;
use App\Http\Controllers\Drive\TrashController;
use App\Http\Controllers\Drive\UploadController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

Route::get('health/ready', [HealthController::class, 'ready'])->name('health.ready');

Route::get('setup', [SetupController::class, 'show'])->middleware('guest')->name('setup');
Route::post('setup', [SetupController::class, 'store'])->middleware(['guest', 'throttle:10,1'])->name('setup.store');

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    // Contas Google
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts/connect', [AccountController::class, 'connect'])->middleware('throttle:10,1')->name('accounts.connect');
    Route::get('accounts/connect/{session}', [AccountController::class, 'connectStatus'])->name('accounts.connect.status');
    Route::post('accounts/connect/{session}/cancel', [AccountController::class, 'connectCancel'])->name('accounts.connect.cancel');
    Route::put('accounts/client', [AccountController::class, 'saveClient'])->name('accounts.client');
    Route::post('accounts/{account}/reconnect', [AccountController::class, 'reconnect'])->middleware('throttle:10,1')->name('accounts.reconnect');
    Route::post('accounts/{account}/refresh', [AccountController::class, 'refresh'])->middleware('throttle:20,1')->name('accounts.refresh');
    Route::patch('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');

    // Gerenciador de arquivos
    Route::get('files', [FileController::class, 'index'])->name('files.index');
    Route::get('files/folder/{folder}', [FileController::class, 'index'])->name('files.folder');
    Route::get('files/statuses', [FileController::class, 'statuses'])->name('files.statuses');
    Route::get('files/{file}/download', [FileController::class, 'download'])->name('files.download');
    Route::get('files/{file}/preview', [FileController::class, 'preview'])->name('files.preview');
    Route::get('files/{file}/drive', [FileController::class, 'openInDrive'])->name('files.drive');
    Route::patch('files/{file}', [FileController::class, 'update'])->name('files.update');
    Route::post('files/{file}/trash', [FileController::class, 'trash'])->name('files.trash');
    Route::post('files/{file}/restore', [FileController::class, 'restore'])->name('files.restore');
    Route::post('files/{file}/retry', [FileController::class, 'retry'])->name('files.retry');
    Route::delete('files/{file}', [FileController::class, 'destroy'])->name('files.destroy');

    Route::get('trash', [TrashController::class, 'index'])->name('trash.index');

    // Busca (arquivos do Drive Central + arquivos que já existiam nas contas)
    Route::get('search', [SearchController::class, 'index'])->name('search.index');
    Route::post('search/reindex', [SearchController::class, 'reindex'])->middleware('throttle:10,1')->name('search.reindex');

    Route::post('folders', [FolderController::class, 'store'])->name('folders.store');
    Route::patch('folders/{folder}', [FolderController::class, 'update'])->name('folders.update');
    Route::delete('folders/{folder}', [FolderController::class, 'destroy'])->name('folders.destroy');

    // Upload em partes
    Route::post('uploads', [UploadController::class, 'store'])->name('uploads.store');
    Route::post('uploads/{file}/chunk', [UploadController::class, 'chunk'])->name('uploads.chunk');
    Route::post('uploads/{file}/complete', [UploadController::class, 'complete'])->name('uploads.complete');
    Route::delete('uploads/{file}', [UploadController::class, 'destroy'])->name('uploads.destroy');
});

require __DIR__.'/settings.php';
