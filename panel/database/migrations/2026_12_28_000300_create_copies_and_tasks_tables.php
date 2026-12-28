<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Other places: MariaDB/MySQL servers (transfers, remote mirrors), S3 and SFTP (off-site copies).
        Schema::create('connections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('provider', 32);
            $table->string('endpoint', 255)->nullable();
            $table->string('region', 64)->nullable();
            $table->text('username')->nullable();
            $table->text('secret')->nullable();
            // S3: the bucket and folder of the copies; SFTP: the folder.
            $table->string('path', 255)->nullable();
            $table->boolean('path_style')->default(false);
            $table->string('tls', 16)->nullable();
            $table->text('host_key')->nullable();
            // S3 and SFTP: files are encrypted with this before they leave (rclone crypt).
            $table->text('crypt_password')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('check_error', 500)->nullable();
            $table->timestamps();
        });

        // Copies on a schedule: the rules of each database, and what else happens to a copy.
        Schema::create('backup_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('rules');
            $table->boolean('enabled')->default(true);
            $table->boolean('verify')->default(false);
            // The S3 or SFTP destination: how long copies stay there, and whether they stay here too.
            $table->foreignId('connection_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('remote_keep_days')->nullable();
            $table->boolean('keep_local')->default(true);
            $table->timestamp('last_due_at')->nullable();
            $table->timestamps();
        });

        // A mirror: a read-only database Mario refreshes from another one, here or on another server.
        Schema::create('mirrors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('databases')->nullOnDelete();
            $table->foreignId('connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('remote_database', 64)->nullable();
            $table->boolean('anonymize')->default(false);
            $table->json('rules');
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_due_at')->nullable();
            $table->string('status', 16)->default('idle');
            $table->string('message', 1000)->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamp('frozen_at')->nullable();
            $table->string('frozen_reason', 500)->nullable();
            $table->timestamps();
        });

        // Dumps on disk.
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->nullable()->constrained()->nullOnDelete();
            $table->string('database_name', 64)->index();
            // manual | scheduled | mirror | safety (before a restore) | upload | found (at a destination)
            $table->string('kind', 16);
            $table->string('path', 255)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedBigInteger('raw_size')->default(0);
            $table->string('sha256', 64)->nullable();
            // table => rows, counted while the dump is written
            $table->json('manifest')->nullable();
            $table->string('note', 255)->nullable();
            $table->boolean('pinned')->default(false);
            $table->boolean('anonymized')->default(false);
            $table->foreignId('connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('remote_path', 500)->nullable();
            $table->string('remote_error', 500)->nullable();
            $table->timestamp('remote_expires_at')->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->string('verify_error', 500)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Transfers that repeat on an interval.
        Schema::create('syncs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 8);
            $table->string('remote_database', 64);
            $table->boolean('anonymize')->default(false);
            $table->unsignedInteger('interval_minutes');
            $table->boolean('enabled')->default(true);
            $table->timestamp('next_run_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Everything that takes time: each row is one detached process, `php artisan mario:task <id>`.
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24)->index();
            $table->foreignId('database_id')->nullable()->constrained()->nullOnDelete();
            $table->string('database_name', 64)->nullable();
            $table->foreignId('sync_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('input');
            $table->json('output')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->string('step', 120)->nullable();
            $table->string('message', 1000)->nullable();
            $table->unsignedBigInteger('bytes_done')->default(0);
            $table->unsignedBigInteger('bytes_total')->nullable();
            $table->json('log')->nullable();
            $table->unsignedInteger('pid')->nullable();
            $table->timestamp('launched_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('cancel_requested_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // Size and activity of each database over time.
        Schema::create('database_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('database', 64);
            $table->string('resolution', 4);
            $table->timestamp('at');
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedInteger('tables')->nullable();
            $table->unsignedBigInteger('reads')->default(0);
            $table->unsignedBigInteger('writes')->default(0);
            $table->unsignedInteger('connections')->nullable();

            $table->unique(['database', 'resolution', 'at']);
            $table->index(['resolution', 'at']);
        });

        // Small switches of the panel, and queries people keep.
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('saved_queries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('sql');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['saved_queries', 'database_metrics', 'tasks', 'syncs', 'backups', 'mirrors', 'backup_plans', 'connections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
