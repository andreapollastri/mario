<?php

namespace Tests\Feature;

use App\Copies\Protection;
use App\Copies\Upcoming;
use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\Sync;
use App\Models\Task;
use App\Models\User;
use App\Tasks\TaskStates;
use App\Tasks\Workers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * What the pages say about what is running, what comes next and which databases could be brought back.
 */
class ActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Database $shop;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'mario.backups.path' => $this->folder = sys_get_temp_dir().'/mario-activity-'.getmypid()]);
        $this->admin = User::factory()->create();
        $this->shop = Database::create(['name' => 'shop']);
        $this->actingAs($this->admin);
    }

    private string $folder;

    public function test_a_task_says_what_it_waits_for(): void
    {
        $copy = $this->task(['kind' => 'backup']);
        $this->assertSame('Waiting: no worker is running', $this->text($copy));

        app(Workers::class)->register(Task::COPIES);
        $this->assertSame('Starts in a moment', $this->text($copy));

        $restore = $this->task(['kind' => 'restore']);
        $this->assertSame('Waiting for the backup of shop to finish: one at a time on each database', $this->text($restore));

        $copy->update(['status' => Task::RUNNING, 'step' => 'Copying the database', 'pid' => getmypid(), 'heartbeat_at' => now()]);
        $this->assertSame('Copying the database', $this->text($copy));
        $other = $this->task(['kind' => 'backup'], Database::create(['name' => 'blog']));
        $this->assertSame('Waiting for a free worker: the only one is busy', $this->text($other));

        $copy->forceFill(['cancel_requested_at' => now()])->save();
        $this->assertStringStartsWith('Stopping', $this->text($copy));
        $later = $this->task(['attempt' => 2, 'run_after' => now()->addMinutes(10)]);
        $this->assertStringContainsString('attempt 2 of 3', $this->text($later));

        // The page asks for the same words, and only for what one can see.
        $this->getJson('/tasks/status?ids='.$copy->id.','.$other->id)->assertOk()
            ->assertJsonPath('active', 4)->assertJsonPath('working', true)->assertJsonCount(2, 'tasks')
            ->assertJsonPath('tasks.0.label', 'Stopping')->assertJsonPath('tasks.1.text', 'Waiting for a free worker: the only one is busy');
        $this->actingAs(User::factory()->asUser([])->create())->getJson('/tasks/status?ids='.$copy->id)->assertOk()->assertJsonPath('active', 0)->assertJsonCount(0, 'tasks');
    }

    public function test_how_long_it_took(): void
    {
        $task = $this->task(['status' => Task::COMPLETED, 'started_at' => now(), 'finished_at' => now()]);
        $this->assertSame('<1s', $task->took());
        $task->finished_at = now()->addSeconds(95);
        $this->assertSame('1m 35s', $task->took());
        $this->assertSame('—', $this->task(['status' => Task::CANCELLED, 'finished_at' => now()])->took());
    }

    public function test_activity_shows_what_runs_what_comes_and_how_it_went(): void
    {
        $this->task(['status' => Task::FAILED, 'message' => 'The disk is full.', 'finished_at' => now()]);
        $this->task(['kind' => 'mirror', 'status' => Task::COMPLETED, 'message' => 'Refreshed: 8 tables.', 'finished_at' => now()]);
        $running = $this->task(['kind' => 'checkup', 'status' => Task::RUNNING]);
        $this->plan($this->shop);

        $this->get('/tasks')->assertOk()->assertSee('Nothing starts at the moment')->assertSee('data-task="'.$running->id.'"', false)
            ->assertSee('The disk is full.')->assertSee('Refreshed: 8 tables.')->assertSee('Coming up');
        $this->get('/tasks?group=mirrors')->assertSee('Refreshed: 8 tables.')->assertDontSee('The disk is full.');
        $this->get('/tasks?state=failed')->assertDontSee('Refreshed: 8 tables.')->assertSee('The disk is full.');
        // The links of before go to their group.
        $this->get('/tasks?kind=mirror')->assertSee('Refreshed: 8 tables.')->assertDontSee('The disk is full.');
    }

    public function test_what_comes_next_is_in_order_and_only_what_one_manages(): void
    {
        $this->travelTo('2026-06-01 12:00:00');
        $blog = Database::create(['name' => 'blog']);
        $copy = Database::create(['name' => 'shop_mirror', 'kind' => Database::KIND_MIRROR]);
        $this->plan($this->shop, '18:00');
        $this->plan($blog, '15:00');
        Mirror::query()->create(['database_id' => $copy->id, 'source_id' => $this->shop->id, 'rules' => [['every' => 'daily', 'at' => '16:00', 'keep_days' => 7]], 'enabled' => true]);
        $server = Connection::create(['name' => 'Old server', 'provider' => 'mariadb', 'endpoint' => 'mysql://db.test']);
        Sync::create(['database_id' => $blog->id, 'connection_id' => $server->id, 'direction' => 'import', 'remote_database' => 'old', 'interval_minutes' => 60, 'enabled' => true, 'next_run_at' => now()->addHour()]);

        $this->assertSame(['old on Old server → blog', 'blog', 'shop → shop_mirror', 'shop'], app(Upcoming::class)->for($this->admin)->pluck('subject')->all());
        $this->assertSame(['shop'], app(Upcoming::class)->for(User::factory()->asUser([$this->shop->id => 'manager', $blog->id => 'editor'])->create())->pluck('subject')->all());
    }

    public function test_which_databases_could_be_brought_back(): void
    {
        foreach (['blog', 'crm', 'docs', 'files', 'games', 'house'] as $name) {
            $$name = Database::create(['name' => $name]);
        }
        Database::create(['name' => 'shop_mirror', 'kind' => Database::KIND_MIRROR]);

        $this->plan($this->shop);                                                   // on a schedule, with copies
        $this->copy($this->shop);
        $this->plan($blog);
        $this->copy($blog);                                                          // the same: one row for each database
        $this->copy($crm, ['verify_error' => 'orders has 3 rows instead of 5.']);    // its last copy does not restore
        $this->copy($docs);                                                          // copied by hand, and never again
        $this->plan($files);                                                         // the first one is coming
        $this->plan($games);
        $this->copy($games);
        $this->task(['status' => Task::FAILED, 'message' => 'The disk is full.', 'finished_at' => now()], $games);
        $uploaded = $this->copy($house, ['kind' => 'upload']);                        // a file from outside is not a copy of it

        $rows = app(Protection::class)->all()->keyBy('database.name');
        $this->assertSame(['blog' => 'ok', 'crm' => 'broken', 'docs' => 'manual', 'files' => 'first', 'games' => 'failing', 'house' => 'none', 'shop' => 'ok'], $rows->map(fn (array $row): string => $row['state'])->sortKeys()->all());
        $this->assertSame(['crm', 'games'], app(Protection::class)->all()->pluck('database.name')->take(2)->all());
        $this->assertSame('The disk is full.', $rows['games']['problem']);

        $this->get('/backups')->assertOk()->assertSee('Does not restore')->assertSee('3 of 7')->assertDontSee('/databases/shop_mirror/backups');
        $this->get('/backups/history?database=house')->assertOk()->assertSee('/backups/'.$uploaded->id)->assertDontSee('/backups/'.($uploaded->id - 1).'"', false);
    }

    public function test_a_failed_task_is_tried_again_by_who_can_ask_for_it(): void
    {
        $manager = User::factory()->asUser([$this->shop->id => 'manager'])->create();
        $failed = $this->task(['status' => Task::FAILED, 'user_id' => $manager->id, 'input' => ['kind' => 'manual'], 'finished_at' => now()]);
        $this->actingAs($manager)->get("/tasks/{$failed->id}")->assertOk()->assertSee('Try again');
        $this->post("/tasks/{$failed->id}/retry")->assertRedirect('/tasks/'.($failed->id + 1));
        $this->assertSame($failed->id, Task::query()->findOrFail($failed->id + 1)->retry_of);

        // Not what only admins ask for, and not without the role any more.
        $copy = $this->task(['kind' => 'copy', 'status' => Task::FAILED, 'user_id' => $manager->id, 'input' => ['to' => 'x'], 'finished_at' => now()]);
        $this->post("/tasks/{$copy->id}/retry")->assertForbidden();
        $this->shop->members()->updateExistingPivot($manager->id, ['role' => 'viewer']);
        $this->assertContains($this->actingAs($manager->fresh())->post("/tasks/{$failed->id}/retry")->status(), [403, 404]);
    }

    public function test_a_file_is_for_who_asked_for_it_while_they_can_read_it(): void
    {
        $viewer = User::factory()->asUser([$this->shop->id => 'viewer'])->create();
        $other = User::factory()->asUser([$this->shop->id => 'viewer'])->create();
        @mkdir($this->folder.'/.downloads', 0700, true);
        file_put_contents($this->folder.'/.downloads/x.sql.gz', 'data');
        $task = $this->task(['kind' => 'download', 'status' => Task::COMPLETED, 'user_id' => $viewer->id, 'finished_at' => now(), 'output' => ['path' => '.downloads/x.sql.gz', 'name' => 'shop.sql.gz', 'size' => 4]]);

        $this->assertStringContainsString('shop.sql.gz', (string) $this->actingAs($viewer)->get("/tasks/{$task->id}/download")->assertOk()->headers->get('Content-Disposition'));
        $this->assertSame(404, $this->actingAs($other)->get("/tasks/{$task->id}/download")->status());
        // Where the file is stays between the panel and the disk.
        $this->assertArrayNotHasKey('path', (array) $task->toApi()['output']);

        $this->shop->members()->updateExistingPivot($viewer->id, ['role' => 'anonymized']);
        $this->assertSame(404, $this->actingAs($viewer->fresh())->get("/tasks/{$task->id}/download")->status());

        unlink($this->folder.'/.downloads/x.sql.gz');
        $this->actingAs($this->admin)->get("/tasks/{$task->id}/download")->assertRedirect("/tasks/{$task->id}")->assertSessionHasErrors('file');
    }

    public function test_the_workers_are_set_from_the_panel(): void
    {
        Process::fake();
        $this->get('/settings/background')->assertOk()->assertSee('Nothing starts at the moment')->assertSee('Start the workers');
        app(Workers::class)->register(Task::COPIES);
        $this->get('/settings/background')->assertOk()->assertDontSee('Nothing starts at the moment')->assertSee('Restart the workers');

        $this->put('/settings/background', ['workers' => 9])->assertSessionHasErrors('workers');
        $this->put('/settings/background', ['workers' => 3])->assertSessionHasNoErrors()->assertSessionHas('status');
        // As root, only the exact command of the sudo rules: the number goes on standard input.
        Process::assertRan(fn ($process) => $process->command === ['sudo', '-n', '/usr/local/bin/mario', 'workers', 'configure'] && $process->input === '{"workers":3}');
        $this->post('/settings/background/restart')->assertSessionHasNoErrors();
        Process::assertRan(fn ($process) => $process->command === ['sudo', '-n', '/usr/local/bin/mario', 'workers', 'restart']);

        $this->actingAs(User::factory()->asUser([$this->shop->id => 'manager'])->create())->get('/settings/background')->assertForbidden();
    }

    public function test_somebody_is_told_when_no_worker_is_there(): void
    {
        app(Workers::class)->register(Task::COPIES);
        $this->travel(2)->minutes();
        $this->assertFalse(app(Workers::class)->working());
        $this->assertFalse(app(Workers::class)->missing(), 'an update takes them away for a moment');

        $this->travel(10)->minutes();
        $this->assertTrue(app(Workers::class)->missing());
        $this->artisan('mario:notifications:check');
        $this->assertSame(1, $this->admin->notifications()->where('data->event', 'worker.down')->count());
        $this->artisan('mario:notifications:check');
        $this->assertSame(1, $this->admin->notifications()->where('data->event', 'worker.down')->count(), 'once is enough');

        DB::table('workers')->update(['seen_at' => now()]);
        $this->assertFalse(app(Workers::class)->missing());
    }

    private function text(Task $task): string
    {
        $this->app->forgetInstance(TaskStates::class);

        return app(TaskStates::class)->text($task->refresh());
    }

    /** @param  array<string, mixed>  $with */
    private function task(array $with, ?Database $database = null): Task
    {
        $database ??= $this->shop;

        return Task::query()->forceCreate($with + ['kind' => 'backup', 'database_id' => $database->id, 'database_name' => $database->name, 'status' => Task::PENDING, 'input' => []]);
    }

    /** @param  array<string, mixed>  $with */
    private function copy(Database $database, array $with = []): Backup
    {
        return Backup::query()->forceCreate($with + ['database_id' => $database->id, 'database_name' => $database->name, 'kind' => 'scheduled', 'path' => $database->name.'/x.sql.gz', 'size' => 1024]);
    }

    private function plan(Database $database, string $at = '03:00'): BackupPlan
    {
        return $database->plan()->create(['enabled' => true, 'rules' => [['every' => 'daily', 'at' => $at, 'keep_days' => 7]]]);
    }
}
