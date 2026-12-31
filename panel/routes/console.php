<?php

use App\Models\AuditLog;
use Illuminate\Support\Facades\Schedule;

// Run by `php artisan schedule:run`, which /etc/cron.d/mario-panel calls every minute.

// Backups, mirrors and recurring transfers that are due, expired copies: tasks for the workers.
Schedule::command('mario:tasks')->everyMinute()->withoutOverlapping(10);

// Slow queries, limits, refused sign-ins, recordings that are due, what to notify.
Schedule::command('mario:monitor')->everyMinute()->withoutOverlapping(5)->runInBackground();

// Structure, copies and access of every database: a task for the workers.
Schedule::command('mario:checkup --queue')->dailyAt('05:20');

// The usage charts: size, rows read and changed, connections; hourly rows, 30 days kept.
Schedule::command('mario:metrics')->everyFiveMinutes()->withoutOverlapping(10);

// MariaDB, the disk, the size limits of databases, updates: notifications.
Schedule::command('mario:notifications:check')->everyTenMinutes()->withoutOverlapping(10);

// Accounts on the server that nothing refers to any more, and anything out of step with the panel.
Schedule::command('mario:sync')->dailyAt('04:40');

// The audit log keeps entries for AUDIT_RETENTION_DAYS (365 by default): older ones go every night.
Schedule::command('model:prune', ['--model' => [AuditLog::class]])->dailyAt('03:30');

// API tokens that ended a week ago.
Schedule::command('sanctum:prune-expired', ['--hours' => 168])->dailyAt('03:35');
