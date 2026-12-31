<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DomainController;
use App\Http\Controllers\Admin\EmailSettingsController;
use App\Http\Controllers\Admin\MonitorController;
use App\Http\Controllers\Admin\NotificationChannelController;
use App\Http\Controllers\Admin\ServerController;
use App\Http\Controllers\Admin\SsoProviderController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WorkersController;
use App\Http\Controllers\AnonymizationController;
use App\Http\Controllers\Auth\EmailCodeController;
use App\Http\Controllers\Auth\PasskeyChallengeController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DatabaseMonitorController;
use App\Http\Controllers\DbUserController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MirrorController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\RowController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SqlController;
use App\Http\Controllers\StructureController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TableController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UpdateController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Single sign-on through an OpenID Connect provider (also used by someone signed in, to confirm it is still them).
Route::middleware('throttle:30,1')->group(function (): void {
    Route::get('/auth/sso/{provider}', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/auth/sso/{provider}/callback', [SsoController::class, 'callback'])->name('sso.callback');
});

Route::middleware('guest')->group(function (): void {
    // The second step with a code by email.
    Route::middleware('throttle:20,1')->group(function (): void {
        Route::get('/email-code', [EmailCodeController::class, 'show'])->name('email-code.show');
        Route::post('/email-code', [EmailCodeController::class, 'store'])->name('email-code.store');
        Route::post('/email-code/resend', [EmailCodeController::class, 'resend'])->name('email-code.resend');
    });

    // The second step with a passkey or a security key of the same account.
    Route::middleware('throttle:two-factor')->group(function (): void {
        Route::get('/two-factor-challenge/passkey/options', [PasskeyChallengeController::class, 'options'])->name('two-factor.passkey.options');
        Route::post('/two-factor-challenge/passkey', [PasskeyChallengeController::class, 'store'])->name('two-factor.passkey');
    });
});

// Where password managers find how to add and manage the passkeys of Mario.
Route::get('/.well-known/passkey-endpoints', fn () => response()->json([
    'enroll' => route('settings.show', ['section' => 'security']),
    'manage' => route('settings.show', ['section' => 'security']),
]))->name('well-known.passkeys');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::permanentRedirect('/security', '/settings');
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::post('/settings/tokens', [SettingsController::class, 'storeToken'])->name('settings.tokens.store');
    Route::delete('/settings/tokens/{tokenId}', [SettingsController::class, 'destroyToken'])->whereNumber('tokenId')->name('settings.tokens.destroy');

    // Codes by email as a second factor: a code proves the mailbox before they are switched on.
    Route::middleware(['password.confirm', 'throttle:12,1'])->group(function (): void {
        Route::post('/settings/email-codes', [SettingsController::class, 'sendEmailCode'])->name('settings.email-codes.send');
        Route::put('/settings/email-codes', [SettingsController::class, 'enableEmailCodes'])->name('settings.email-codes.enable');
        Route::delete('/settings/email-codes', [SettingsController::class, 'disableEmailCodes'])->name('settings.email-codes.disable');
    });
    Route::delete('/settings/sign-ins/{identity}', [SettingsController::class, 'destroyIdentity'])->whereNumber('identity')->name('settings.identities.destroy');

    // The bell: what Mario told this account.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationController::class, 'show'])->whereUuid('id')->name('notifications.show');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::delete('/notifications', [NotificationController::class, 'clear'])->name('notifications.clear');

    // Everything below until the databases is for admins only.
    Route::middleware('admin')->group(function (): void {
        // Where notifications go, and which.
        Route::get('/settings/notifications', [NotificationChannelController::class, 'index'])->name('notification-channels.index');
        Route::post('/settings/notifications', [NotificationChannelController::class, 'store'])->name('notification-channels.store');
        Route::put('/settings/notifications/{channel}', [NotificationChannelController::class, 'update'])->whereNumber('channel')->name('notification-channels.update');
        Route::delete('/settings/notifications/{channel}', [NotificationChannelController::class, 'destroy'])->whereNumber('channel')->name('notification-channels.destroy');
        Route::post('/settings/notifications/{channel}/test', [NotificationChannelController::class, 'test'])->whereNumber('channel')->middleware('throttle:12,1')->name('notification-channels.test');

        // Who can sign in: admins, and users of some databases.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/settings/users/new', [UserController::class, 'create'])->name('users.create');
            Route::post('/settings/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/settings/users/{user}', [UserController::class, 'edit'])->whereNumber('user')->name('users.edit');
            Route::put('/settings/users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
            Route::post('/settings/users/{user}/reset-link', [UserController::class, 'sendResetLink'])->whereNumber('user')->middleware('throttle:6,1')->name('users.reset-link');
            Route::delete('/settings/users/{user}', [UserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
        });

        // Single sign-on: the OpenID Connect providers people can sign in with.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/sso', [SsoProviderController::class, 'index'])->name('sso.providers.index');
            Route::put('/settings/sso/only', [SsoProviderController::class, 'only'])->name('sso.providers.only');
            Route::post('/settings/sso', [SsoProviderController::class, 'store'])->name('sso.providers.store');
            Route::put('/settings/sso/{provider}', [SsoProviderController::class, 'update'])->name('sso.providers.update');
            Route::delete('/settings/sso/{provider}', [SsoProviderController::class, 'destroy'])->name('sso.providers.destroy');
        });
        Route::post('/settings/sso/{slug}/test', [SsoProviderController::class, 'test'])->middleware('throttle:12,1')->name('sso.providers.test');

        // How the panel sends email (password resets, codes by email), over panel/.env.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/email', [EmailSettingsController::class, 'show'])->name('email-settings.show');
            Route::put('/settings/email', [EmailSettingsController::class, 'update'])->name('email-settings.update');
            Route::post('/settings/email/test', [EmailSettingsController::class, 'test'])->middleware('throttle:6,1')->name('email-settings.test');
            Route::delete('/settings/email', [EmailSettingsController::class, 'destroy'])->name('email-settings.destroy');
        });

        // The domains of MariaDB and of the panel: moved by the root tool, `mario domains`.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/domains', [DomainController::class, 'show'])->name('domains.show');
            Route::put('/settings/domains', [DomainController::class, 'update'])->middleware('throttle:12,1')->name('domains.update');
        });
        // The workers that do backups, mirrors and transfers: kept by the root tool, `mario workers`.
        Route::get('/settings/background', [WorkersController::class, 'show'])->name('workers.show');
        Route::put('/settings/background', [WorkersController::class, 'update'])->middleware('throttle:12,1')->name('workers.update');
        Route::post('/settings/background/restart', [WorkersController::class, 'restart'])->middleware('throttle:12,1')->name('workers.restart');

        Route::get('/settings/domains/status', [DomainController::class, 'status'])->name('domains.status');

        // Who signed in, who tried, and who changed what.
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('/audit-log/export', [AuditLogController::class, 'export'])->middleware('throttle:12,1')->name('audit.export');
    });

    // Databases: people see the ones they are a member of. Creating, duplicating and dropping them,
    // and their size limits, are for admins.
    Route::get('/databases', [DatabaseController::class, 'index'])->name('databases.index');
    Route::middleware('admin')->group(function (): void {
        Route::get('/databases/new', [DatabaseController::class, 'create'])->name('databases.create');
        Route::post('/databases', [DatabaseController::class, 'store'])->name('databases.store');
        Route::post('/databases/adopt', [DatabaseController::class, 'adopt'])->name('databases.adopt');
        Route::post('/databases/{database}/duplicate', [DatabaseController::class, 'duplicate'])->name('databases.duplicate');
        Route::delete('/databases/{database}', [DatabaseController::class, 'destroy'])->middleware('password.confirm')->name('databases.destroy');
        Route::post('/databases/{database}/mirrors', [MirrorController::class, 'store'])->name('mirrors.store');
        Route::get('/mirrors', [MirrorController::class, 'index'])->name('mirrors.index');
        Route::get('/mirrors/new', [MirrorController::class, 'create'])->name('mirrors.create');
        Route::post('/mirrors', [MirrorController::class, 'storeRemote'])->name('mirrors.store-remote');
    });

    Route::prefix('/databases/{database}')->group(function (): void {
        // Anyone with a role. Who may only see anonymized data gets anonymized data.
        Route::middleware('database:anonymized')->group(function (): void {
            Route::get('/', [OverviewController::class, 'show'])->name('databases.show');
            Route::get('/tables', [TableController::class, 'index'])->name('tables.index');
            Route::get('/diagram', [TableController::class, 'diagram'])->name('databases.diagram');
            Route::get('/tables/{table}', [TableController::class, 'show'])->name('tables.show');
            Route::get('/tables/{table}/structure', [TableController::class, 'structure'])->name('tables.structure');
            Route::get('/tables/{table}/row', [RowController::class, 'show'])->name('rows.show');
            Route::get('/tables/{table}/cell', [RowController::class, 'cell'])->name('rows.cell');
            Route::get('/tables/{table}/export', [ExportController::class, 'table'])->middleware('throttle:30,1')->name('tables.export');
            Route::post('/export', [ExportController::class, 'database'])->middleware('throttle:12,1')->name('databases.export');
            Route::get('/connect', [DatabaseController::class, 'connect'])->name('databases.connect');
            Route::get('/connect/mario-ca.pem', [DatabaseController::class, 'authority'])->name('databases.authority');
            Route::get('/usage', [OverviewController::class, 'usage'])->name('databases.usage');
        });

        Route::middleware('database:viewer')->group(function (): void {
            // The monitor: what is wrong, what is slow. Its samples hold real values.
            Route::get('/monitor', [DatabaseMonitorController::class, 'problems'])->name('monitor.database');
            Route::get('/monitor/slow-queries', [DatabaseMonitorController::class, 'slow'])->name('databases.slow');
            Route::get('/monitor/slow-queries/{digest}', [DatabaseMonitorController::class, 'slowQuery'])->where('digest', '[0-9a-f]{40}')->name('databases.slow.show');
            Route::get('/monitor/recordings', [DatabaseMonitorController::class, 'recordings'])->name('databases.recordings');
            Route::get('/monitor/recordings/{recording}', [DatabaseMonitorController::class, 'recording'])->whereNumber('recording')->name('recordings.show');

            Route::get('/sql', [SqlController::class, 'show'])->name('sql.show');
            Route::post('/sql', [SqlController::class, 'run'])->middleware('throttle:120,1')->name('sql.run');
            Route::post('/queries', [SqlController::class, 'store'])->name('queries.store');
            Route::delete('/queries/{query}', [SqlController::class, 'destroy'])->whereNumber('query')->name('queries.destroy');
        });

        Route::middleware('database:editor,database')->group(function (): void {
            Route::get('/tables/{table}/new', [RowController::class, 'create'])->name('rows.create');
            Route::get('/tables/{table}/edit', [RowController::class, 'edit'])->name('rows.edit');
            Route::post('/tables/{table}/rows', [RowController::class, 'store'])->name('rows.store');
            Route::put('/tables/{table}/rows', [RowController::class, 'update'])->name('rows.update');
            Route::patch('/tables/{table}/rows', [RowController::class, 'change'])->name('rows.change');
            Route::delete('/tables/{table}/rows', [RowController::class, 'destroy'])->name('rows.destroy');
            Route::post('/tables/{table}/import', [RowController::class, 'import'])->name('rows.import');
        });

        // The structure, the people, the copies: for the managers of the database.
        Route::middleware('database:manager,database')->group(function (): void {
            Route::post('/tables', [StructureController::class, 'store'])->name('tables.store');
            Route::put('/tables/{table}', [StructureController::class, 'update'])->name('tables.update');
            Route::delete('/tables/{table}', [StructureController::class, 'destroy'])->name('tables.destroy');
            Route::post('/tables/{table}/truncate', [StructureController::class, 'truncate'])->name('tables.truncate');
            Route::post('/tables/{table}/maintain', [StructureController::class, 'maintain'])->name('tables.maintain');
            Route::post('/tables/{table}/columns', [StructureController::class, 'storeColumn'])->name('columns.store');
            Route::put('/tables/{table}/columns/{column}', [StructureController::class, 'updateColumn'])->name('columns.update');
            Route::delete('/tables/{table}/columns/{column}', [StructureController::class, 'destroyColumn'])->name('columns.destroy');
            Route::post('/tables/{table}/indexes', [StructureController::class, 'storeIndex'])->name('indexes.store');
            Route::delete('/tables/{table}/indexes/{index}', [StructureController::class, 'destroyIndex'])->name('indexes.destroy');
            Route::post('/tables/{table}/foreign-keys', [StructureController::class, 'storeForeignKey'])->name('foreign-keys.store');
            Route::delete('/tables/{table}/foreign-keys/{key}', [StructureController::class, 'destroyForeignKey'])->name('foreign-keys.destroy');
            Route::put('/plan', [BackupController::class, 'plan'])->name('backups.plan');
            Route::post('/backups/upload', [BackupController::class, 'upload'])->name('backups.upload');
            Route::post('/import', [BackupController::class, 'import'])->name('databases.import');
            Route::post('/restore/{backup}', [BackupController::class, 'restore'])->whereNumber('backup')->name('backups.restore');
        });

        Route::middleware('database:manager')->group(function (): void {
            Route::get('/access', [AccessController::class, 'show'])->name('databases.access');
            Route::put('/access', [AccessController::class, 'update'])->name('access.update');
            Route::post('/access/users', [AccessController::class, 'storeUser'])->name('access.users.store');
            Route::put('/access/users/{dbUser}', [AccessController::class, 'updateUser'])->name('access.users.update');
            Route::delete('/access/users/{dbUser}', [AccessController::class, 'destroyUser'])->name('access.users.destroy');

            Route::get('/anonymization', [AnonymizationController::class, 'show'])->name('anonymization.show');
            Route::put('/anonymization', [AnonymizationController::class, 'update'])->name('anonymization.update');
            Route::put('/anonymization/locale', [AnonymizationController::class, 'locale'])->name('anonymization.locale');

            Route::get('/backups', [BackupController::class, 'index'])->name('databases.backups');
            Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');

            Route::get('/mirror', [MirrorController::class, 'show'])->name('databases.mirror');
            Route::get('/settings', [DatabaseController::class, 'settings'])->name('databases.settings');
            Route::put('/settings', [DatabaseController::class, 'update'])->name('databases.update');
            Route::post('/monitor/checkup', [DatabaseMonitorController::class, 'checkup'])->middleware('throttle:12,1')->name('databases.checkup');
            Route::post('/monitor/problems/{problem}', [DatabaseMonitorController::class, 'ignore'])->whereNumber('problem')->name('databases.problems.ignore');
            Route::delete('/monitor/slow-queries', [DatabaseMonitorController::class, 'forgetSlow'])->name('databases.slow.forget');
            Route::post('/monitor/recordings', [DatabaseMonitorController::class, 'record'])->middleware('throttle:12,1')->name('recordings.store');
            Route::delete('/monitor/recordings/{recording}', [DatabaseMonitorController::class, 'forgetRecording'])->whereNumber('recording')->name('recordings.destroy');
            Route::get('/monitor/live', [DatabaseMonitorController::class, 'live'])->name('databases.live');
            Route::delete('/connections/{process}', [DatabaseMonitorController::class, 'stop'])->whereNumber('process')->name('processes.kill');
            Route::get('/monitor/limits', [DatabaseMonitorController::class, 'limits'])->name('databases.limits');
            Route::put('/monitor/limits', [DatabaseMonitorController::class, 'updateLimits'])->name('databases.limits.update');
            Route::match(['get', 'post'], '/monitor/connect', [DatabaseMonitorController::class, 'doctor'])->middleware('throttle:60,1')->name('databases.doctor');
        });

        // Mirrors: a read-only copy with its history. For admins.
        Route::middleware('admin')->group(function (): void {
            Route::put('/mirror', [MirrorController::class, 'update'])->name('mirrors.update');
            Route::post('/mirror/run', [MirrorController::class, 'run'])->name('mirrors.run');
            Route::post('/mirror/accept', [MirrorController::class, 'accept'])->middleware('password.confirm')->name('mirrors.accept');
        });
    })->scopeBindings();

    // Copies: of one database for its managers, all of them for admins.
    Route::middleware('admin')->group(function (): void {
        Route::get('/backups', [BackupController::class, 'all'])->name('backups.index');
        Route::get('/backups/history', [BackupController::class, 'history'])->name('backups.history');
        Route::get('/backups/destinations', [BackupController::class, 'destinations'])->name('backups.destinations');
    });
    Route::prefix('/backups/{backup}')->whereNumber('backup')->group(function (): void {
        Route::get('/', [BackupController::class, 'show'])->name('backups.show');
        Route::get('/download', [BackupController::class, 'download'])->name('backups.download');
        Route::post('/verify', [BackupController::class, 'verify'])->name('backups.verify');
        Route::post('/send', [BackupController::class, 'send'])->name('backups.send');
        Route::post('/pin', [BackupController::class, 'pin'])->name('backups.pin');
        Route::post('/restore-new', [BackupController::class, 'restoreNew'])->middleware('admin')->name('backups.restore-new');
        Route::delete('/', [BackupController::class, 'destroy'])->name('backups.destroy');
    });

    // The users of MariaDB.
    Route::get('/db-users', [DbUserController::class, 'index'])->name('db-users.index');
    Route::post('/db-users', [DbUserController::class, 'store'])->name('db-users.store');
    Route::get('/db-users/{dbUser}', [DbUserController::class, 'show'])->name('db-users.show');
    Route::put('/db-users/{dbUser}', [DbUserController::class, 'update'])->name('db-users.update');
    Route::post('/db-users/{dbUser}/password', [DbUserController::class, 'password'])->name('db-users.password');
    Route::put('/db-users/{dbUser}/grants', [DbUserController::class, 'grants'])->name('db-users.grants');
    Route::delete('/db-users/{dbUser}', [DbUserController::class, 'destroy'])->name('db-users.destroy');

    // What is running, and what ran.
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/status', [TaskController::class, 'status'])->name('tasks.status');
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->whereNumber('task')->name('tasks.show');
    Route::post('/tasks/{task}/cancel', [TaskController::class, 'cancel'])->whereNumber('task')->name('tasks.cancel');
    Route::post('/tasks/{task}/retry', [TaskController::class, 'retry'])->whereNumber('task')->name('tasks.retry');
    Route::get('/tasks/{task}/download', [TaskController::class, 'download'])->whereNumber('task')->name('tasks.download');

    // Transfers, connections and updates: for admins only.
    Route::middleware('admin')->group(function (): void {
        // The monitor of the whole server.
        Route::prefix('/monitor')->controller(MonitorController::class)->group(function (): void {
            Route::get('/', 'index')->name('monitor.index');
            Route::get('/problems', 'problems')->name('monitor.problems');
            Route::post('/problems/{problem}', 'ignore')->whereNumber('problem')->name('monitor.problems.ignore');
            Route::post('/checkup', 'checkup')->middleware('throttle:12,1')->name('monitor.checkup');
            Route::get('/slow-queries', 'slow')->name('monitor.slow');
            Route::get('/live', 'live')->name('monitor.live');
            Route::delete('/connections/{process}', 'stop')->whereNumber('process')->name('monitor.stop');
            Route::get('/sign-ins', 'signIns')->name('monitor.sign-ins');
            Route::get('/log', 'log')->name('monitor.log');
            Route::get('/settings', 'settings')->name('monitor.settings');
            Route::put('/settings', 'update')->name('monitor.settings.update');
            Route::put('/limits', 'updateLimits')->name('monitor.limits.update');
        });
        Route::prefix('/monitor')->controller(ServerController::class)->group(function (): void {
            Route::get('/performance', 'performance')->name('monitor.performance');
            Route::put('/performance', 'tune')->name('monitor.performance.update');
            Route::post('/performance/restart', 'restart')->name('monitor.performance.restart');
            Route::put('/firewall', 'firewall')->name('monitor.firewall.update');
        });

        Route::get('/transfers', [TransferController::class, 'index'])->name('transfers.index');
        Route::get('/transfers/servers', [TransferController::class, 'servers'])->name('transfers.servers');
        Route::get('/transfers/new', [TransferController::class, 'create'])->name('transfers.create');
        Route::post('/transfers', [TransferController::class, 'store'])->name('transfers.store');
        Route::put('/syncs/{sync}', [SyncController::class, 'update'])->whereNumber('sync')->name('syncs.update');
        Route::post('/syncs/{sync}/run', [SyncController::class, 'run'])->whereNumber('sync')->name('syncs.run');
        Route::delete('/syncs/{sync}', [SyncController::class, 'destroy'])->whereNumber('sync')->name('syncs.destroy');

        Route::get('/connections', [ConnectionController::class, 'index'])->name('connections.index');
        Route::get('/connections/new', [ConnectionController::class, 'create'])->name('connections.create');
        Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
        Route::get('/connections/{connection}', [ConnectionController::class, 'show'])->whereNumber('connection')->name('connections.show');
        Route::put('/connections/{connection}', [ConnectionController::class, 'update'])->whereNumber('connection')->name('connections.update');
        Route::delete('/connections/{connection}', [ConnectionController::class, 'destroy'])->whereNumber('connection')->name('connections.destroy');
        Route::post('/connections/{connection}/check', [ConnectionController::class, 'check'])->whereNumber('connection')->middleware('throttle:30,1')->name('connections.check');
        Route::post('/connections/{connection}/discover', [ConnectionController::class, 'discover'])->whereNumber('connection')->middleware('throttle:12,1')->name('connections.discover');

        // Updates.
        Route::get('/updates', [UpdateController::class, 'show'])->name('updates.show');
        Route::get('/updates/status', [UpdateController::class, 'status'])->name('updates.status');
        Route::post('/updates/check', [UpdateController::class, 'check'])->name('updates.check');
        Route::post('/updates/start', [UpdateController::class, 'start'])->name('updates.start');
        Route::post('/updates/channel', [UpdateController::class, 'channel'])->name('updates.channel');
        Route::post('/updates/auto', [UpdateController::class, 'auto'])->name('updates.auto');
        Route::post('/updates/system/start', [UpdateController::class, 'systemStart'])->name('updates.system.start');
        Route::post('/updates/mariadb/start', [UpdateController::class, 'mariadbStart'])->name('updates.mariadb.start');
        Route::post('/updates/system/auto', [UpdateController::class, 'systemAuto'])->name('updates.system.auto');
    });
});
