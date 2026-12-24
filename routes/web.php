<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ManageController;
use Illuminate\Support\Facades\Route;

Route::get('auth/state', [AuthController::class, 'state']);
Route::middleware('throttle:auth')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/forgot', [AuthController::class, 'forgot']);
    Route::post('auth/reset', [AuthController::class, 'reset']);
});
Route::post('auth/logout', [AuthController::class, 'logout']);

Route::prefix('app-api')->middleware(['workspace', 'throttle:api'])->group(function () {
    require __DIR__.'/app.php';
    Route::put('profile', [AuthController::class, 'profile']);
    Route::put('password', [AuthController::class, 'password']);
    // API tokens can only be managed from a signed-in browser, never with another token.
    Route::get('tokens', [ManageController::class, 'tokens']);
    Route::post('tokens', [ManageController::class, 'createToken']);
    Route::delete('tokens/{id}', [ManageController::class, 'deleteToken'])->whereNumber('id');
});

Route::get('reset-password/{token}', fn () => view('app'))->name('password.reset');
Route::view('/', 'app');
