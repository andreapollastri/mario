<?php

use App\Http\Controllers\Api\ApiDocsController;
use App\Http\Controllers\Api\BackupApiController;
use App\Http\Controllers\Api\ConnectionApiController;
use App\Http\Controllers\Api\DataApiController;
use App\Http\Controllers\Api\DatabaseApiController;
use App\Http\Controllers\Api\DbUserApiController;
use App\Http\Controllers\Api\MirrorApiController;
use App\Http\Controllers\Api\MonitorApiController;
use App\Http\Controllers\Api\ServerApiController;
use App\Http\Controllers\Api\SyncApiController;
use App\Http\Controllers\Api\TaskApiController;
use App\Http\Controllers\Api\UserApiController;
use Illuminate\Support\Facades\Route;

Route::get('/docs', [ApiDocsController::class, 'index'])->name('api.docs');
Route::get('/openapi.yaml', [ApiDocsController::class, 'spec'])->name('api.openapi');

// A token does what its owner may do in the panel, within the limits of the token (`token`).
Route::middleware(['auth:sanctum', 'token', 'throttle:api'])->name('api.')->group(function (): void {
    Route::get('/me', [ServerApiController::class, 'me'])->name('me');

    Route::get('/databases', [DatabaseApiController::class, 'index'])->name('databases.index');
    Route::middleware('admin')->group(function (): void {
        Route::post('/databases', [DatabaseApiController::class, 'store'])->name('databases.store');
        // A database, its user, its addresses and its backups in one call: for scripts and deploys.
        Route::post('/databases/provision', [DatabaseApiController::class, 'provision'])->name('databases.provision');
        Route::delete('/databases/{database}', [DatabaseApiController::class, 'destroy'])->name('databases.destroy');
        Route::post('/databases/{database}/duplicate', [DatabaseApiController::class, 'duplicate'])->name('databases.duplicate');
        Route::get('/server', [ServerApiController::class, 'show'])->name('server');
    });

    Route::prefix('/databases/{database}')->group(function (): void {
        Route::middleware('database:anonymized')->group(function (): void {
            Route::get('/', [DatabaseApiController::class, 'show'])->name('databases.show');
            Route::get('/usage', [DatabaseApiController::class, 'usage'])->name('databases.usage');
            Route::get('/tables', [DataApiController::class, 'tables'])->name('tables.index');
            Route::get('/tables/{table}', [DataApiController::class, 'table'])->name('tables.show');
            Route::get('/tables/{table}/rows', [DataApiController::class, 'rows'])->name('rows.index');
            Route::get('/export', [DataApiController::class, 'export'])->middleware('throttle:12,1')->name('databases.export');
        });
        // Reading with SQL is a POST: a token that can only read may use it too.
        Route::post('/query', [DataApiController::class, 'query'])->middleware('database:viewer')->withoutMiddleware('token')->middleware('token:query')->name('query');
        // So is a file of what it can read, written in the background.
        Route::post('/exports', [DataApiController::class, 'prepare'])->middleware('database:anonymized')->withoutMiddleware('token')->middleware('token:query', 'throttle:12,1')->name('databases.exports');

        Route::middleware('database:editor,database')->group(function (): void {
            Route::post('/tables/{table}/rows', [DataApiController::class, 'store'])->name('rows.store');
            Route::patch('/tables/{table}/rows', [DataApiController::class, 'update'])->name('rows.update');
            Route::delete('/tables/{table}/rows', [DataApiController::class, 'destroy'])->name('rows.destroy');
        });

        // The monitor of the database.
        Route::controller(MonitorApiController::class)->group(function (): void {
            Route::middleware('database:viewer')->group(function (): void {
                Route::get('/problems', 'problems')->name('databases.problems');
                Route::get('/slow-queries', 'slow')->name('databases.slow');
                Route::get('/slow-queries/{digest}', 'slowQuery')->name('databases.slow.show');
                Route::get('/recordings', 'recordings')->name('databases.recordings');
                Route::get('/recordings/{recording}', 'recording')->whereNumber('recording')->name('recordings.show');
            });
            Route::middleware('database:manager')->group(function (): void {
                Route::post('/checkup', 'checkup')->middleware('throttle:12,1')->name('databases.checkup');
                Route::patch('/problems/{problem}', 'updateProblem')->whereNumber('problem')->name('problems.update');
                Route::post('/recordings', 'record')->name('recordings.store');
                Route::get('/connections', 'connections')->name('databases.connections');
                Route::delete('/connections/{process}', 'stop')->whereNumber('process')->name('databases.connections.destroy');
                Route::get('/limits', 'limits')->name('databases.limits');
                Route::patch('/limits', 'setLimits')->name('databases.limits.update');
                Route::post('/diagnose', 'diagnose')->middleware('throttle:60,1')->name('databases.diagnose');
            });
        });

        Route::middleware('database:manager')->group(function (): void {
            Route::patch('/', [DatabaseApiController::class, 'update'])->name('databases.update');
            Route::get('/access', [DatabaseApiController::class, 'access'])->name('access.show');
            Route::put('/access', [DatabaseApiController::class, 'setAccess'])->name('access.update');
            Route::get('/anonymization', [DataApiController::class, 'anonymization'])->name('anonymization.show');
            Route::put('/anonymization', [DataApiController::class, 'setAnonymization'])->name('anonymization.update');
            Route::get('/backups', [BackupApiController::class, 'index'])->name('databases.backups.index');
            Route::post('/backups', [BackupApiController::class, 'store'])->name('databases.backups.store');
            Route::get('/backup-plan', [BackupApiController::class, 'plan'])->name('databases.plan.show');
            Route::get('/mirror', [MirrorApiController::class, 'show'])->name('mirror.show');
        });
        Route::middleware('database:manager,database')->group(function (): void {
            Route::match(['put', 'post'], '/backups/upload', [BackupApiController::class, 'upload'])->name('databases.backups.upload');
            Route::put('/backup-plan', [BackupApiController::class, 'setPlan'])->name('databases.plan.update');
            Route::post('/restore', [BackupApiController::class, 'restore'])->name('databases.restore');
        });
        Route::middleware('admin')->group(function (): void {
            Route::post('/mirrors', [MirrorApiController::class, 'store'])->name('mirrors.store');
            Route::patch('/mirror', [MirrorApiController::class, 'update'])->name('mirror.update');
            Route::post('/mirror/run', [MirrorApiController::class, 'run'])->name('mirror.run');
            Route::post('/mirror/accept', [MirrorApiController::class, 'accept'])->name('mirror.accept');
        });
    });

    Route::prefix('/backups/{backup}')->whereNumber('backup')->controller(BackupApiController::class)->group(function (): void {
        Route::get('/', 'show')->name('backups.show');
        Route::get('/download', 'download')->name('backups.download');
        Route::patch('/', 'update')->name('backups.update');
        Route::post('/verify', 'verify')->name('backups.verify');
        Route::post('/send', 'send')->name('backups.send');
        Route::delete('/', 'destroy')->name('backups.destroy');
    });

    // The users of MariaDB.
    Route::controller(DbUserApiController::class)->prefix('/db-users')->group(function (): void {
        Route::get('/', 'index')->name('db-users.index');
        Route::post('/', 'store')->name('db-users.store');
        Route::get('/{dbUser}', 'show')->name('db-users.show');
        Route::patch('/{dbUser}', 'update')->name('db-users.update');
        Route::put('/{dbUser}/grants', 'grants')->name('db-users.grants');
        Route::post('/{dbUser}/password', 'password')->name('db-users.password');
        Route::delete('/{dbUser}', 'destroy')->name('db-users.destroy');
    });

    Route::get('/tasks', [TaskApiController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/{task}', [TaskApiController::class, 'show'])->whereNumber('task')->name('tasks.show');
    Route::post('/tasks/{task}/cancel', [TaskApiController::class, 'cancel'])->whereNumber('task')->name('tasks.cancel');
    Route::post('/tasks/{task}/retry', [TaskApiController::class, 'retry'])->whereNumber('task')->name('tasks.retry');
    Route::get('/tasks/{task}/download', [TaskApiController::class, 'download'])->whereNumber('task')->name('tasks.download');

    // Other servers, destinations of the copies, transfers, and the accounts of the panel: for admins.
    Route::middleware('admin')->group(function (): void {
        // The monitor of the whole server.
        Route::prefix('/server')->controller(MonitorApiController::class)->name('server.')->group(function (): void {
            Route::get('/metrics', 'metrics')->name('metrics');
            Route::get('/problems', 'problems')->name('problems');
            Route::get('/slow-queries', 'slow')->name('slow');
            Route::get('/connections', 'connections')->name('connections');
            Route::delete('/connections/{process}', 'stopAny')->whereNumber('process')->name('connections.destroy');
            Route::get('/sign-ins', 'signIns')->name('sign-ins');
            Route::get('/log', 'log')->name('log');
            Route::get('/settings', 'settings')->name('settings');
            Route::patch('/settings', 'setSettings')->name('settings.update');
        });

        Route::get('/backups', [BackupApiController::class, 'all'])->name('backups.index');
        Route::get('/mirrors', [MirrorApiController::class, 'index'])->name('mirrors.index');
        Route::post('/mirrors', [MirrorApiController::class, 'storeRemote'])->name('mirrors.store-remote');
        Route::post('/transfers', [SyncApiController::class, 'transfer'])->name('transfers.store');

        Route::get('/providers', [ConnectionApiController::class, 'providers'])->name('providers');
        Route::apiResource('connections', ConnectionApiController::class)->whereNumber('connection');
        Route::post('/connections/{connection}/check', [ConnectionApiController::class, 'check'])->whereNumber('connection')->name('connections.check');
        Route::get('/connections/{connection}/databases', [ConnectionApiController::class, 'databases'])->whereNumber('connection')->name('connections.databases');
        Route::post('/connections/{connection}/discover', [ConnectionApiController::class, 'discover'])->whereNumber('connection')->name('connections.discover');

        Route::apiResource('syncs', SyncApiController::class)->whereNumber('sync');
        Route::post('/syncs/{sync}/run', [SyncApiController::class, 'run'])->whereNumber('sync')->name('syncs.run');

        Route::get('/users', [UserApiController::class, 'index'])->name('users.index');
        Route::post('/users', [UserApiController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserApiController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::patch('/users/{user}', [UserApiController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::put('/users/{user}/databases', [UserApiController::class, 'databases'])->whereNumber('user')->name('users.databases');
        Route::post('/users/{user}/reset-link', [UserApiController::class, 'resetLink'])->whereNumber('user')->middleware('throttle:6,1')->name('users.reset-link');
        Route::delete('/users/{user}', [UserApiController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
    });
});
