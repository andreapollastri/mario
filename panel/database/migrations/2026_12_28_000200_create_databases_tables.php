<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The databases Mario looks after, and from where each one can be reached.
        Schema::create('databases', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('note', 255)->nullable();
            // database | mirror (a read-only copy only Mario writes to)
            $table->string('kind', 16)->default('database');
            // any | list (database_networks) | none (this server only)
            $table->string('access', 8)->default('none');
            $table->unsignedBigInteger('size_limit')->nullable();
            $table->boolean('over_limit')->default(false);
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedInteger('tables_count')->nullable();
            $table->unsignedBigInteger('rows_count')->nullable();
            $table->timestamp('measured_at')->nullable();
            // The language of the invented values in anonymized copies (a Faker locale).
            $table->string('mask_locale', 8)->default('en_US');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('database_networks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->constrained()->cascadeOnDelete();
            $table->string('network', 64);
            $table->string('note', 120)->nullable();
            $table->timestamps();

            $table->unique(['database_id', 'network']);
        });

        // What a column becomes in an anonymized copy, when it is not the default for its name.
        Schema::create('mask_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->constrained()->cascadeOnDelete();
            $table->string('table_name', 64);
            $table->string('column_name', 64);
            $table->string('formatter', 64);
            $table->timestamps();

            $table->unique(['database_id', 'table_name', 'column_name']);
        });

        // Panel users and what each may do in a database: anonymized, viewer, editor, manager.
        Schema::create('database_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('database_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->timestamps();

            $table->unique(['database_id', 'user_id']);
        });

        // MariaDB users: one row here is an account for each network that may use it.
        Schema::create('db_users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 32)->unique();
            $table->string('note', 255)->nullable();
            // The mysql_native_password hash, encrypted: never the password itself.
            $table->text('password_hash');
            $table->boolean('require_tls')->default(true);
            $table->unsignedInteger('max_connections')->nullable();
            $table->boolean('locked')->default(false);
            // A scope on every database, the ones created later too; null: only db_grants.
            $table->string('all_scope', 16)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('db_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('db_user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('database_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 16);
            $table->timestamps();

            $table->unique(['db_user_id', 'database_id']);
        });

        // Accounts that lost their access but still own views, triggers or routines: kept, locked.
        Schema::create('retired_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('user', 128);
            $table->string('host', 255);
            $table->timestamps();

            $table->unique(['user', 'host']);
        });
    }

    public function down(): void
    {
        foreach (['retired_accounts', 'db_grants', 'db_users', 'database_members', 'mask_rules', 'database_networks', 'databases'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
