<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tasks are jobs of the queue now (App\Jobs\RunTask), not processes of their own.
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('launched_at');
        });
        Schema::table('tasks', function (Blueprint $table) {
            // The last time its job was put in the queue, or asked for its turn.
            $table->timestamp('queued_at')->nullable();
            // What failed on a schedule is tried again: which attempt this is, of which task, and when.
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->unsignedBigInteger('retry_of')->nullable()->index();
            $table->timestamp('run_after')->nullable();
        });

        // The workers that are there, one line for each process.
        Schema::create('workers', function (Blueprint $table) {
            $table->unsignedInteger('pid')->primary();
            $table->string('queue', 16);
            $table->timestamp('started_at');
            $table->timestamp('seen_at')->index();
        });

        // A recurring transfer remembers every choice made for it.
        Schema::table('syncs', function (Blueprint $table) {
            $table->boolean('tables_only')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('syncs', fn (Blueprint $table) => $table->dropColumn('tables_only'));
        Schema::dropIfExists('workers');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['retry_of']);
            $table->dropColumn(['queued_at', 'attempt', 'retry_of', 'run_after']);
            $table->timestamp('launched_at')->nullable();
        });
    }
};
