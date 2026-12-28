<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Choices of the panel that are not of one database: thresholds, limits of the server.
        Schema::create('panel_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        // Slow queries by day: the ones that differ only by their values are one.
        Schema::create('slow_queries', function (Blueprint $table) {
            $table->id();
            $table->string('database', 64);
            $table->string('digest', 40);
            $table->date('day');
            $table->string('verb', 16);
            $table->text('shape');
            // The slowest one of the day, as it was sent.
            $table->text('sample');
            $table->string('db_user', 128)->nullable();
            $table->string('host', 255)->nullable();
            $table->unsignedInteger('calls')->default(0);
            $table->double('total_ms')->default(0);
            $table->double('max_ms')->default(0);
            $table->double('lock_ms')->default(0);
            $table->unsignedBigInteger('rows_examined')->default(0);
            $table->unsignedBigInteger('rows_sent')->default(0);
            $table->unsignedBigInteger('rows_affected')->default(0);
            $table->timestamp('first_at')->nullable();
            $table->timestamp('last_at')->nullable();

            $table->unique(['database', 'digest', 'day']);
            $table->index(['day', 'database']);
        });

        // Every statement of a database for a few minutes, and what came out of it.
        Schema::create('recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('seconds');
            $table->boolean('scheduled')->default(false);
            $table->unsignedInteger('statements')->default(0);
            $table->unsignedInteger('requests')->default(0);
            $table->double('total_ms')->default(0);
            $table->boolean('truncated')->default(false);
            $table->json('queries')->nullable();
            $table->json('timeline')->nullable();
            $table->json('findings')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // What the monitor found: each problem once, for as long as it is there.
        Schema::create('problems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->nullable()->constrained()->cascadeOnDelete();
            // queries | checkup | security
            $table->string('source', 16);
            $table->string('kind', 48);
            // error | warning | info
            $table->string('level', 8);
            $table->string('fingerprint', 40)->unique();
            $table->string('title', 255);
            $table->text('detail');
            $table->text('advice')->nullable();
            $table->json('data')->nullable();
            $table->unsignedInteger('times')->default(1);
            $table->timestamp('first_at');
            $table->timestamp('last_at');
            $table->timestamp('ignored_at')->nullable();
            $table->timestamp('resolved_at')->nullable();

            $table->index(['database_id', 'resolved_at', 'ignored_at']);
        });

        // The server over time, every five minutes and then by the hour.
        Schema::create('server_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('resolution', 4);
            $table->timestamp('at');
            $table->float('cpu')->nullable();
            $table->float('memory')->nullable();
            $table->float('swap')->nullable();
            $table->float('disk')->nullable();
            $table->unsignedInteger('connections')->nullable();
            $table->unsignedInteger('running')->nullable();
            $table->unsignedBigInteger('queries')->default(0);
            $table->unsignedBigInteger('slow')->default(0);
            $table->unsignedBigInteger('refused')->default(0);

            $table->unique(['resolution', 'at']);
        });

        // Sign-ins MariaDB refused, by day.
        Schema::create('refused_sign_ins', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('address', 64);
            $table->string('user', 128);
            $table->string('database', 64)->default('');
            $table->unsignedInteger('times')->default(0);
            $table->timestamp('first_at');
            $table->timestamp('last_at');

            $table->unique(['day', 'address', 'user', 'database']);
        });

        Schema::table('databases', function (Blueprint $table) {
            // What is worth a notification: {"slow_per_hour": 20, "query_seconds": 300, "lock_seconds": 60, "connections": 50}
            $table->json('alerts')->nullable();
            // The monitor stops what goes over these.
            $table->unsignedInteger('max_query_seconds')->nullable();
            $table->unsignedInteger('max_idle_transaction_seconds')->nullable();
            // A short recording by itself, every so many hours.
            $table->unsignedInteger('record_every_hours')->nullable();
            $table->timestamp('recorded_at')->nullable();
        });

        Schema::table('db_users', function (Blueprint $table) {
            // MariaDB itself enforces these, on each account.
            $table->float('max_statement_seconds')->nullable();
            $table->unsignedInteger('max_queries_per_hour')->nullable();
            $table->unsignedInteger('max_updates_per_hour')->nullable();
            $table->unsignedInteger('max_connections_per_hour')->nullable();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->unsignedInteger('per_minute')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', fn (Blueprint $table) => $table->dropColumn('per_minute'));
        Schema::table('db_users', fn (Blueprint $table) => $table->dropColumn(['max_statement_seconds', 'max_queries_per_hour', 'max_updates_per_hour', 'max_connections_per_hour']));
        Schema::table('databases', fn (Blueprint $table) => $table->dropColumn(['alerts', 'max_query_seconds', 'max_idle_transaction_seconds', 'record_every_hours', 'recorded_at']));
        foreach (['refused_sign_ins', 'server_metrics', 'problems', 'recordings', 'slow_queries', 'panel_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
