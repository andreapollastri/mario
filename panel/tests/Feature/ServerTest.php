<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Database;
use App\Models\Problem;
use App\Models\Task;
use App\Models\User;
use App\Monitor\ServerCheckup;
use App\Services\MarioFirewall;
use App\Services\MarioTuning;
use App\Services\MarioUpdates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/** What the panel asks root for: how MariaDB is set, the firewall, when MariaDB can stop. */
class ServerTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private const array TUNED = [
        'server' => ['ram' => 4294967296, 'cpus' => 2, 'disk' => 'nvme', 'data' => 1073741824],
        'choices' => ['profile' => 'fast', 'memory' => 'auto', 'connections' => 'auto', 'swap' => 'auto', 'auto' => true],
        'settings' => ['innodb_buffer_pool_size' => 2684354560, 'max_connections' => 200],
        'running' => ['innodb_buffer_pool_size' => 134217728, 'max_connections' => 200],
        'restart_needed' => ['innodb_buffer_pool_size'],
        'swap' => ['total' => 4294967296, 'used' => 1048576, 'files' => [4294967296], 'note' => null],
        'memory_pressure' => 0.4, 'applied_at' => '2026-12-28T10:00:00Z',
    ];

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().'/mario-server-test-'.uniqid();
        mkdir($this->folder);
        config(['services.mario.tuning.state' => $this->folder.'/tune.json', 'mario.firewall.state' => $this->folder.'/firewall.json']);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        rmdir($this->folder);

        parent::tearDown();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);

        return $user;
    }

    private function write(string $file, array $state): void
    {
        file_put_contents("{$this->folder}/{$file}.json", json_encode($state));
    }

    private function assertRan(array $command, ?string $input = null): void
    {
        Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['sudo', '-n', '/usr/local/bin/mario', ...$command] && ($input === null || $process->input === $input));
    }

    public function test_performance_says_what_was_chosen_and_what_waits(): void
    {
        $this->admin();
        $this->get('/monitor/performance')->assertOk()->assertSee('sudo mario tune apply')->assertDontSee('How to set it');

        $this->write('tune', self::TUNED);
        $this->get('/monitor/performance')->assertOk()->assertSee('1 setting waits for a restart')->assertSee('innodb_buffer_pool_size')->assertSee('2.50 GB')->assertSee('4.00 GB');

        $this->write('tune', ['restart_needed' => [], 'own' => ['lock_wait_timeout'], 'temporary' => ['path' => '/var/tmp', 'memory' => false, 'limit' => 21474836480], 'settings' => ['tmpdir' => '/var/tmp'] + self::TUNED['settings'], 'running' => ['tmpdir' => '/var/tmp']] + self::TUNED);
        $this->get('/monitor/performance')->assertOk()->assertDontSee('for a restart of MariaDB:')->assertSee('/var/tmp')->assertSee('up to 20.00 GB')->assertSee('Set by you')->assertSee('MariaDB first');

        $this->actingAs(User::factory()->create(['role' => 'member']))->get('/monitor/performance')->assertForbidden();
    }

    public function test_the_choices_go_to_root_on_standard_input(): void
    {
        $this->admin();
        $this->write('tune', self::TUNED);
        Process::fake();

        $this->put('/monitor/performance', ['profile' => 'safe', 'memory' => '60', 'swap' => 'fixed', 'swap_size' => '4', 'auto' => '1'])->assertRedirect('/monitor/performance')->assertSessionHas('status');
        $this->assertRan(['tune', 'configure'], '{"auto":"on","profile":"safe","memory":60,"swap":"4"}');
        $this->assertSame('safe', AuditLog::query()->where('event', 'engine.tuned')->sole()->properties['profile']);

        $this->put('/monitor/performance', ['profile' => 'turbo', 'memory' => '99', 'swap' => 'fixed'])->assertSessionHasErrors(['profile', 'memory', 'swap_size']);
    }

    public function test_ssh_with_a_password_is_a_problem_until_it_is_not(): void
    {
        $this->setUpMariaDb();
        $open = fn (): array => Problem::query()->where('kind', 'ssh-passwords')->whereNull('resolved_at')->pluck('level')->all();
        foreach ([[null, []], [['passwords' => true, 'root' => true], ['warning']], [['passwords' => true, 'root' => false], ['info']], [['passwords' => false, 'root' => false], []]] as [$ssh, $levels]) {
            $this->write('tune', ['ssh' => $ssh] + self::TUNED);
            app(ServerCheckup::class)->run();
            $this->assertSame($levels, $open());
        }
    }

    public function test_mariadb_is_not_restarted_under_a_copy(): void
    {
        $this->admin();
        Process::fake(fn () => Process::result('', 'Still running: copy of shop.', 1));
        $this->post('/monitor/performance/restart')->assertSessionHasErrors(['server' => 'Still running: copy of shop.']);
        $this->assertRan(['tune', 'restart']);
        $this->assertSame(0, AuditLog::query()->where('event', 'engine.restarted')->count());
    }

    public function test_the_command_lines_are_the_ones_of_the_sudoers_file(): void
    {
        Process::fake();
        $this->write('firewall', ['enabled' => true]);
        $sudoers = (string) file_get_contents(base_path('../config/mario-panel.sudoers.example'));

        app(MarioTuning::class)->configure(['profile' => 'fast', 'memory' => null, 'swap' => 'auto', 'auto' => true]);
        app(MarioTuning::class)->restart();
        foreach ([fn (MarioFirewall $it) => $it->turn(true), fn (MarioFirewall $it) => $it->turn(false), fn (MarioFirewall $it) => $it->sync()] as $act) {
            $act(app(MarioFirewall::class));
        }
        $updates = app(MarioUpdates::class);
        $updates->startMariaDb();
        $updates->startSystem();
        $updates->start(true);
        $updates->setChannel('beta');
        $updates->setSystemAutomatic(false);

        Process::assertRanTimes(function (PendingProcess $process) use ($sudoers): bool {
            $this->assertMatchesRegularExpression('/^[^#]*'.preg_quote(implode(' ', array_slice($process->command, 2)), '/').'(, \\\\)?$/m', $sudoers);

            return true;
        }, 10);
    }

    public function test_the_lists_of_the_databases_open_the_port(): void
    {
        $database = fn (string $name, string $access, array $networks = []) => tap(Database::query()->create(['name' => $name, 'access' => $access]), fn (Database $database) => $database->networks()->createMany(array_map(fn (string $network): array => ['network' => $network], $networks)));
        $database('shop', 'list', ['203.0.113.7', '198.51.100.0/24', '2001:db8::/48']);
        $database('blog', 'list', ['198.51.100.9', '203.0.113.7']);
        // Listed once, then closed: its addresses are kept, and do not count.
        $database('old', 'none', ['192.0.2.1']);
        foreach (['198.51.100.200' => 900, '192.0.2.66' => 400, '192.0.2.67' => 3, '127.0.0.1' => 5000] as $address => $times) {
            DB::table('refused_sign_ins')->insert(['day' => now()->utc()->toDateString(), 'address' => $address, 'user' => 'root', 'times' => $times, 'first_at' => now(), 'last_at' => now()]);
        }

        $lists = app(MarioFirewall::class)->lists();
        $this->assertFalse($lists['open']);
        $this->assertEqualsCanonicalizing(['198.51.100.0/24', '2001:db8::/48', '203.0.113.7'], $lists['networks']);
        $this->assertSame(['192.0.2.66'], $lists['banned'], 'An address that a list has is never blocked, nor is this server.');

        $this->artisan('mario:networks', ['--json' => true])->expectsOutput(json_encode($lists))->assertSuccessful();

        $database('open', 'any');
        $this->assertTrue(app(MarioFirewall::class)->lists()['open']);

        $this->setUpMariaDb();
        $this->admin();
        $this->get('/monitor/settings')->assertOk()->assertSee('sudo mario firewall on')->assertSee('192.0.2.66');
        $this->put('/monitor/settings', ['slow_seconds' => '1', 'ban_after' => ''])->assertSessionHasNoErrors();
        $this->assertSame([], app(MarioFirewall::class)->lists()['banned']);
    }

    public function test_the_firewall_hears_of_a_change_only_when_it_is_on(): void
    {
        Process::fake();
        app(MarioFirewall::class)->sync();
        Process::assertNothingRan();

        $this->write('firewall', ['enabled' => true, 'open' => false, 'networks' => []]);
        app(MarioFirewall::class)->sync();
        $this->assertRan(['firewall', 'sync']);

        $this->setUpMariaDb();
        $this->admin();
        $this->get('/monitor/settings')->assertOk()->assertSee('Turn off');
        $this->put('/monitor/firewall', ['enabled' => '0'])->assertSessionHas('status');
        $this->assertRan(['firewall', 'off']);
    }

    public function test_the_server_waits_for_what_is_running(): void
    {
        Sleep::fake();
        $this->artisan('mario:idle')->assertSuccessful();

        $database = Database::query()->create(['name' => 'shop']);
        $task = Task::query()->forceCreate(['input' => [], 'kind' => 'backup', 'database_id' => $database->id, 'database_name' => 'shop', 'status' => Task::RUNNING, 'heartbeat_at' => now(), 'started_at' => now()]);
        $this->artisan('mario:idle')->expectsOutputToContain('Still running')->assertFailed();

        $task->update(['status' => Task::COMPLETED]);
        $this->artisan('mario:idle', ['--wait' => 60])->assertSuccessful();

        // A recording only listens.
        Task::query()->forceCreate(['input' => [], 'kind' => 'record', 'database_id' => $database->id, 'database_name' => 'shop', 'status' => Task::RUNNING, 'heartbeat_at' => now(), 'started_at' => now()]);
        $this->artisan('mario:idle')->assertSuccessful();
    }

    public function test_the_update_of_mariadb(): void
    {
        $path = $this->folder.'/update.json';
        config(['services.mario.updates.state' => $path]);
        $this->write('update', ['channel' => 'stable', 'current' => '1.0.0', 'system' => ['mariadb' => ['version' => '11.8.6', 'available' => '11.8.8']]]);
        $this->admin();
        Process::fake();

        $this->get('/updates')->assertOk()->assertSee('11.8.6')->assertSee('Update MariaDB to 11.8.8');
        $this->post('/updates/mariadb/start')->assertSessionHas('status', 'Update of MariaDB started.');
        $this->assertRan(['update', 'mariadb-start']);
    }
}
