<?php

// No session and no CSRF here: callers authenticate with a token or a webhook secret.
use App\Http\Controllers\HookController;
use Illuminate\Support\Facades\Route;

Route::any('hooks/{token}', HookController::class)->middleware('throttle:webhook');
Route::prefix('api/v1')->middleware(['workspace:token', 'throttle:api'])->group(__DIR__.'/app.php');
