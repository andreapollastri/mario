<?php

namespace Tests\Feature;

use App\Copies\BackupStore;
use App\Jobs\RunTask;
use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\Task;
use App\Models\User;
use App\Tasks\Reaper;
use App\Tasks\Runner;
use App\Tasks\Tasks;
use App\Tasks\Turn;
use App\Tasks\Workers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * What takes time is a job of the queue: whose turn it is, what happens when a worker goes away, and
 * what is tried again. No MariaDB is needed: a copy of a database that is not there fails, and that is
 * all these tests want from it.
 */
class QueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'mario.engine.socket' => '', 'mario.engine.host' => '127.0.0.1', 'mario.engine.port' => 1]);
    }

    public function test_what_is_asked_waits_in_the_queue_for_a_worker(): void
    {
        $shop = $this->shop();
        $task = app(Tasks::class)->backup($shop, $this->admin());
        $this->assertSame(Task::PENDING, $task->status);
        $this->assertSame(1, Queue::connection()->pendingSize(Task::COPIES));

        // The same click twice is one task.
        $this->assertSame($task->id, app(Tasks::class)->backup($shop, $this->admin())->id);
        $this->assertSame(1, DB::table('jobs')->count());

        // Looking keeps no copy waiting: it has a queue of its own.
        app(Tasks::class)->checkup($shop);
        $this->assertSame(1, Queue::connection()->pendingSize(Task::MONITOR));

        $this->work(Task::COPIES);
        $this->assertSame(Task::FAILED, $task->refresh()->status);
        $this->assertNotNull($task->started_at);
        $this->assertSame(0, Queue::connection()->size(Task::COPIES));
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_one_task_at_a_time_on_a_database(): void
    {
        $shop = $this->shop();
        $first = $this->task($shop, ['status' => Task::RUNNING]);
        $second = $this->task($shop, ['kind' => 'verify']);
        $third = $this->task($shop, ['kind' => 'restore']);
        $other = $this->task($this->shop('blog'));
        $turn = app(Turn::class);

        $this->assertSame($first->id, $turn->blocking($second)?->id);
        $this->assertNull($turn->blocking($other));
        $this->assertNull($turn->blocking($this->task($shop, ['kind' => 'checkup'])));

        // Asked for its turn too early, it goes back in the queue.
        RunTask::enqueue($second);
        $this->work(Task::COPIES);
        $this->assertSame(Task::PENDING, $second->refresh()->status);
        $this->assertSame(1, Queue::connection()->delayedSize(Task::COPIES));

        // In the order they were asked for.
        $first->update(['status' => Task::COMPLETED]);
        $this->assertNull($turn->blocking($second));
        $this->assertSame($second->id, $turn->blocking($third)?->id);

        // What waits for a later time keeps nobody waiting.
        $second->update(['run_after' => now()->addHour()]);
        $this->assertNull($turn->blocking($third));
    }

    public function test_a_mirror_waits_for_a_restore_of_its_source(): void
    {
        $shop = $this->shop();
        $copy = $this->shop('shop_mirror', Database::KIND_MIRROR);
        Mirror::query()->create(['database_id' => $copy->id, 'source_id' => $shop->id, 'rules' => Mirror::DEFAULT_RULES, 'enabled' => true]);
        $mirror = $this->task($copy, ['kind' => 'mirror']);
        $restore = $this->task($shop, ['kind' => 'restore', 'status' => Task::RUNNING]);
        $this->assertSame($restore->id, app(Turn::class)->blocking($mirror)?->id);

        $restore->update(['status' => Task::PENDING]);
        $mirror->update(['status' => Task::RUNNING]);
        $this->assertSame($mirror->id, app(Turn::class)->blocking($restore)?->id);
    }

    public function test_a_task_that_lost_its_worker_is_said_to_have_failed(): void
    {
        $shop = $this->shop();
        $gone = $this->task($shop, ['kind' => 'restore', 'status' => Task::RUNNING, 'pid' => 4194999, 'started_at' => now(), 'heartbeat_at' => now(), 'user_id' => $this->admin()->id]);
        $silent = $this->task($this->shop('blog'), ['status' => Task::RUNNING, 'started_at' => now()->subHour(), 'heartbeat_at' => now()->subMinutes(10), 'user_id' => $this->admin()->id]);
        $alive = $this->task($this->shop('crm'), ['status' => Task::RUNNING, 'pid' => getmypid(), 'started_at' => now(), 'heartbeat_at' => now()]);

        app(Reaper::class)->reap();

        $this->assertSame(Task::FAILED, $gone->refresh()->status);
        $this->assertStringContainsString('among its backups', (string) $gone->message);
        $this->assertSame(Task::FAILED, $silent->refresh()->status);
        $this->assertSame(Task::RUNNING, $alive->refresh()->status);
    }

    public function test_the_half_copy_of_a_killed_task_goes_with_it(): void
    {
        config(['mario.backups.path' => $folder = sys_get_temp_dir().'/mario-queue-'.getmypid()]);
        foreach (['shop', 'blog', '.tmp'] as $name) {
            @mkdir("{$folder}/{$name}", 0700, true);
            file_put_contents("{$folder}/{$name}/x.sql.gz.part", 'half');
        }
        file_put_contents("{$folder}/shop/y.sql.gz", 'whole');
        $this->task($this->shop(), ['status' => Task::RUNNING, 'pid' => 4194999, 'started_at' => now(), 'heartbeat_at' => now()]);

        // Another database may be writing its own.
        app(Reaper::class)->reap();
        $this->assertFileDoesNotExist("{$folder}/shop/x.sql.gz.part");
        $this->assertFileExists("{$folder}/shop/y.sql.gz");
        $this->assertFileExists("{$folder}/blog/x.sql.gz.part");

        // What nobody has written for hours is nobody's.
        app(BackupStore::class)->sweep();
        $this->assertFileExists("{$folder}/blog/x.sql.gz.part");
        array_map(fn (string $name): bool => touch("{$folder}/{$name}/x.sql.gz.part", time() - 7 * 3600), ['blog', '.tmp']);
        app(BackupStore::class)->sweep();
        $this->assertFileDoesNotExist("{$folder}/blog/x.sql.gz.part");
        $this->assertFileDoesNotExist("{$folder}/.tmp/x.sql.gz.part");
        File::deleteDirectory($folder);
    }

    public function test_a_task_with_no_job_goes_back_in_the_queue(): void
    {
        $old = $this->task($this->shop());
        app(Reaper::class)->requeue();
        $this->assertSame(1, Queue::connection()->pendingSize(Task::COPIES));
        $this->assertNotNull($old->refresh()->queued_at);

        // It has its job now: once is enough.
        app(Reaper::class)->requeue();
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_what_fails_on_a_schedule_is_tried_again(): void
    {
        $this->freezeTime();
        $shop = $this->shop();
        $plan = new BackupPlan(['rules' => [['every' => 'daily', 'at' => now()->addHours(12)->format('H:i'), 'keep_days' => 7]], 'enabled' => true]);
        $plan->database()->associate($shop)->save();

        $first = app(Tasks::class)->scheduledBackup($plan, 7 * 24);
        app(Runner::class)->run($first);
        $this->assertSame(Task::FAILED, $first->refresh()->status);
        $this->assertStringContainsString('Mario tries again at', (string) $first->message);

        $second = Task::query()->where('retry_of', $first->id)->sole();
        $this->assertSame([2, Task::PENDING], [$second->attempt, $second->status]);
        $this->assertEqualsWithDelta(600, now()->diffInSeconds($second->run_after), 1);

        $this->travel(11)->minutes();
        app(Runner::class)->run($second);
        $third = Task::query()->where('retry_of', $first->id)->latest('id')->firstOrFail();
        $this->assertSame(3, $third->attempt);

        // Enough: the message does not promise another one.
        $this->travel(31)->minutes();
        app(Runner::class)->run($third);
        $this->assertStringNotContainsString('tries again', (string) $third->refresh()->message);
        $this->assertSame(3, Task::query()->count());
    }

    public function test_somebody_who_asks_does_not_wait_for_the_next_attempt(): void
    {
        $shop = $this->shop();
        $admin = $this->admin();
        $waiting = $this->task($shop, ['input' => ['kind' => 'manual'], 'attempt' => 2, 'run_after' => now()->addMinutes(10)]);

        $task = app(Tasks::class)->backup($shop, $admin);
        $this->assertSame($waiting->id, $task->id);
        $this->assertNull($task->run_after);
        $this->assertSame(1, Queue::connection()->pendingSize(Task::COPIES));
    }

    public function test_what_failed_can_be_tried_again_by_hand(): void
    {
        $shop = $this->shop();
        $admin = $this->admin();
        $failed = $this->task($shop, ['status' => Task::FAILED, 'input' => ['kind' => 'manual', 'keep_days' => 5], 'attempt' => 3]);

        $again = app(Tasks::class)->retry($failed, $admin);
        $this->assertNotSame($failed->id, $again->id);
        $this->assertSame([1, $failed->id, 5], [$again->attempt, $again->retry_of, $again->input['keep_days']]);

        // Not when what it needs is gone.
        $backup = Backup::query()->forceCreate(['database_id' => $shop->id, 'database_name' => 'shop', 'kind' => 'manual', 'path' => 'shop/x.sql.gz', 'size' => 1]);
        $verify = $this->task($shop, ['kind' => 'verify', 'status' => Task::FAILED, 'input' => ['backup_id' => $backup->id]]);
        $this->assertTrue(app(Tasks::class)->canRetry($verify));
        $backup->delete();
        $this->assertFalse(app(Tasks::class)->canRetry($verify));
        $this->assertFalse(app(Tasks::class)->canRetry($this->task($shop, ['status' => Task::COMPLETED])));
    }

    public function test_whether_the_workers_are_there(): void
    {
        $workers = app(Workers::class);
        $this->assertFalse($workers->working());
        $this->artisan('mario:workers')->expectsOutputToContain('none is running')->assertFailed();

        $workers->register(Task::COPIES);
        $this->assertTrue($workers->working());
        $this->artisan('mario:workers')->expectsOutputToContain('1 worker')->assertSuccessful();

        // Silent for a while: gone, unless it is in the middle of something.
        $this->travel(5)->minutes();
        $this->assertFalse($workers->working());
        $task = $this->task($this->shop(), ['status' => Task::RUNNING, 'pid' => getmypid(), 'heartbeat_at' => now()]);
        $this->assertTrue($workers->working());

        $task->update(['status' => Task::COMPLETED]);
        $workers->leave();
        $this->assertSame(0, DB::table('workers')->count());
    }

    private function work(string $queue): void
    {
        app('queue.worker')->runNextJob('database', $queue, new WorkerOptions(sleep: 0, maxTries: 0, timeout: 0));
    }

    private function admin(): User
    {
        return User::query()->where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);
    }

    private function shop(string $name = 'shop', string $kind = 'database'): Database
    {
        return Database::query()->create(['name' => $name, 'kind' => $kind]);
    }

    /** @param  array<string, mixed>  $values */
    private function task(Database $database, array $values = []): Task
    {
        return Task::query()->forceCreate($values + ['kind' => 'backup', 'input' => [], 'database_id' => $database->id, 'database_name' => $database->name, 'status' => Task::PENDING]);
    }
}
