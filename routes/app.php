<?php

// Shared by the screens (session) and the public API (token).
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExecutionController as Runs;
use App\Http\Controllers\ManageController as Manage;
use App\Http\Controllers\WorkflowController as Flows;
use Illuminate\Support\Facades\Route;

Route::get('dashboard', [Manage::class, 'dashboard']);
Route::get('nodes', [Manage::class, 'nodes']);
Route::get('templates', [Manage::class, 'templates']);
Route::post('templates/{key}', [Manage::class, 'useTemplate']);

Route::get('workflows', [Flows::class, 'index']);
Route::post('workflows', [Flows::class, 'store']);
Route::post('workflows/validate', [Flows::class, 'check']);
Route::post('workflows/import', [Flows::class, 'import']);
Route::get('workflows/{id}', [Flows::class, 'show'])->whereNumber('id');
Route::put('workflows/{id}', [Flows::class, 'update'])->whereNumber('id');
Route::delete('workflows/{id}', [Flows::class, 'destroy'])->whereNumber('id');
Route::post('workflows/{id}/status', [Flows::class, 'status'])->whereNumber('id');
Route::post('workflows/{id}/run', [Flows::class, 'run'])->whereNumber('id');
Route::post('workflows/{id}/duplicate', [Flows::class, 'duplicate'])->whereNumber('id');
Route::get('workflows/{id}/export', [Flows::class, 'export'])->whereNumber('id');
Route::get('workflows/{id}/versions', [Flows::class, 'versions'])->whereNumber('id');
Route::post('workflows/{id}/versions/{version}', [Flows::class, 'restore'])->whereNumber(['id', 'version']);
Route::post('workflows/{id}/webhook', [Flows::class, 'webhook'])->whereNumber('id');
Route::get('workflows/{id}/webhook-logs', [Flows::class, 'logs'])->whereNumber('id');

Route::get('executions', [Runs::class, 'index']);
Route::get('executions/{id}', [Runs::class, 'show'])->whereNumber('id');
Route::post('executions/{id}/cancel', [Runs::class, 'cancel'])->whereNumber('id');
Route::post('executions/{id}/rerun', [Runs::class, 'rerun'])->whereNumber('id');
Route::post('executions/{id}/resume', [Runs::class, 'resume'])->whereNumber('id');

Route::get('credentials', [Manage::class, 'credentials']);
Route::post('credentials', [Manage::class, 'saveCredential']);
Route::put('credentials/{id}', [Manage::class, 'saveCredential'])->whereNumber('id');
Route::delete('credentials/{id}', [Manage::class, 'deleteCredential'])->whereNumber('id');

Route::get('records', [Manage::class, 'records']);
Route::post('records', [Manage::class, 'createRecord']);
Route::delete('records/{id}', [Manage::class, 'deleteRecord'])->whereNumber('id');

Route::get('workspace', [Manage::class, 'workspace']);
Route::put('workspace', [Manage::class, 'renameWorkspace']);
Route::post('workspaces', [Manage::class, 'createWorkspace']);
Route::post('switch', [Manage::class, 'switch']);
Route::post('members', [Manage::class, 'addMember']);
Route::delete('members/{id}', [Manage::class, 'removeMember'])->whereNumber('id');
Route::get('audit', [Manage::class, 'audits']);
