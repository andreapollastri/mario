<?php

namespace Tests\Feature;

use App\Access\Accounts;
use App\Access\DbUsers;
use App\Browser\Browser;
use App\Browser\RowKey;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Sync;
use App\Models\Task;
use App\Models\User;
use App\Tasks\Tasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * Every page opens, for who may see it, and stays closed for the others.
 */
class PagesTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private Database $shop;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->shop = $this->shop();
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['role' => 'user']);
        app(Accounts::class)->setDatabases($user, ['mt_shop' => $role]);

        return $user;
    }

    /** @return list<string> */
    private function databasePages(): array
    {
        $key = RowKey::encode(['id' => 1]);

        return [
            '/databases/mt_shop', '/databases/mt_shop?range=30d', '/databases/mt_shop?range[]=x', '/databases/mt_shop/tables', '/databases/mt_shop/diagram', '/databases/mt_shop/diagram?columns=keys',
            '/databases/mt_shop/tables/customers', '/databases/mt_shop/tables/customers?q=a&sort=id&dir=desc&per=25',
            '/databases/mt_shop/tables/customers?filter[0][c]=id&filter[0][o]=gte&filter[0][v]=1',
            '/databases/mt_shop/tables/customers/structure', '/databases/mt_shop/tables/best_customers', '/databases/mt_shop/tables/best_customers/structure',
            "/databases/mt_shop/tables/customers/row?key={$key}",
            '/databases/mt_shop/connect',
        ];
    }

    /** @return list<string> */
    private function monitorPages(): array
    {
        return ['/databases/mt_shop/monitor', '/databases/mt_shop/monitor?state=solved', '/databases/mt_shop/monitor/slow-queries', '/databases/mt_shop/monitor/slow-queries?days=30&sort=rows', '/databases/mt_shop/monitor/recordings'];
    }

    /** @return list<string> */
    private function monitorTools(): array
    {
        return ['/databases/mt_shop/monitor/live', '/databases/mt_shop/monitor/limits', '/databases/mt_shop/monitor/connect', '/databases/mt_shop/monitor/connect?user=mt_app&address=203.0.113.9'];
    }

    public function test_an_admin_opens_everything(): void
    {
        $key = RowKey::encode(['id' => 1]);
        [$app] = app(DbUsers::class)->create(['name' => 'mt_app', 'databases' => ['mt_shop' => 'write']], $this->admin);
        $backup = app(Tasks::class)->backup($this->shop, $this->admin)->output['backup_id'];
        $this->actingAs($this->admin)->post('/databases/mt_shop/mirrors', ['name' => 'mt_mirror', 'anonymize' => 1])->assertSessionHasNoErrors()->assertRedirect('/databases/mt_mirror/mirror');
        $server = Connection::query()->create(['name' => 'Itself', 'provider' => 'mariadb', 'endpoint' => 'mysql://127.0.0.1:'.config('mario.engine.port'), 'username' => config('mario.engine.username'), 'secret' => config('mario.engine.password'), 'tls' => 'off']);
        $space = Connection::query()->create(['name' => 'Bucket', 'provider' => 'aws', 'region' => 'eu-west-1', 'path' => 'copies', 'username' => 'a', 'secret' => 'b']);
        Sync::query()->create(['database_id' => $this->shop->id, 'connection_id' => $server->id, 'direction' => 'import', 'remote_database' => 'mt_x', 'interval_minutes' => 60, 'enabled' => true, 'next_run_at' => now()]);

        foreach ([
            '/dashboard', '/dashboard?range=30d', '/databases', '/databases/new', '/mirrors', '/mirrors/new', '/mirrors/new?connection=here', "/mirrors/new?connection={$server->id}", ...$this->databasePages(),
            '/databases/mt_shop/tables/customers/new', "/databases/mt_shop/tables/customers/new?from={$key}", "/databases/mt_shop/tables/customers/edit?key={$key}",
            '/databases/mt_shop/tables/customers/structure?column=email',
            '/databases/mt_shop/sql', '/databases/mt_shop/access', '/databases/mt_shop/backups', '/databases/mt_shop/mirror', '/databases/mt_shop/anonymization',
            '/databases/mt_shop/anonymization?table=orders', '/databases/mt_shop/settings',
            '/databases/mt_mirror', '/databases/mt_mirror/tables', '/databases/mt_mirror/tables/customers', '/databases/mt_mirror/mirror', '/databases/mt_mirror/settings', '/databases/mt_mirror/connect', '/databases/mt_mirror/anonymization',
            '/backups', '/backups/history', '/backups/history?database=mt_shop', '/backups/destinations', "/backups/{$backup}", '/db-users', "/db-users/{$app->name}", '/tasks', '/tasks?kind=backup', '/tasks?group=mirrors&state=failed', '/tasks/1',
            '/transfers', '/transfers/servers', '/transfers/new', "/transfers/new?connection={$server->id}", "/transfers/new?connection={$server->id}&direction=export",
            '/connections/new', '/connections/new?provider=aws', '/connections/new?provider=sftp', "/connections/{$server->id}", "/connections/{$space->id}",
            '/settings', '/settings?section=security', '/settings?section=tokens', '/settings/users', '/settings/users/new', '/settings/users/'.$this->member('editor')->id,
            ...$this->monitorPages(), ...$this->monitorTools(),
            '/monitor', '/monitor?range=30d', '/monitor/problems', '/monitor/problems?group=security&state=ignored', '/monitor/slow-queries', '/monitor/live', '/monitor/sign-ins', '/monitor/log', '/monitor/log?q=error', '/monitor/settings', '/monitor/performance',
            '/settings/notifications', '/settings/notifications?tab=panel', '/settings/email', '/settings/domains', '/updates', '/audit-log', '/settings/sso', '/notifications',
        ] as $page) {
            $response = $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get($page);
            $this->assertSame(200, $response->status(), $page.': '.$response->status().' '.($response->headers->get('Location') ?? $response->exception?->getMessage()));
        }
    }

    public function test_each_role_opens_its_pages_and_no_more(): void
    {
        $key = RowKey::encode(['id' => 1]);
        $editor = ['/databases/mt_shop/tables/customers/new', "/databases/mt_shop/tables/customers/edit?key={$key}"];
        $manager = ['/databases/mt_shop/access', '/databases/mt_shop/backups', '/databases/mt_shop/mirror', '/databases/mt_shop/anonymization', '/databases/mt_shop/settings', '/db-users', ...$this->monitorTools()];
        $admin = ['/databases/new', '/mirrors', '/mirrors/new', '/backups', '/backups/history', '/backups/destinations', '/transfers', '/transfers/servers', '/connections', '/settings/users', '/updates', '/settings/domains', '/monitor', '/monitor/problems', '/monitor/live', '/monitor/log', '/monitor/settings'];
        $viewer = ['/databases/mt_shop/sql', ...$this->monitorPages()];
        $always = ['/dashboard', '/dashboard?range=7d', '/databases', '/tasks', '/notifications', '/settings', '/settings?section=tokens'];

        foreach (['anonymized' => [[], [...$viewer, ...$editor, ...$manager]], 'viewer' => [$viewer, [...$editor, ...$manager]], 'editor' => [[...$viewer, ...$editor], $manager], 'manager' => [[...$viewer, ...$editor, ...$manager], []]] as $role => [$open, $closed]) {
            $user = $this->member($role);
            foreach ([...$always, ...$open, ...$this->databasePages()] as $page) {
                $response = $this->actingAs($user)->get($page);
                $this->assertSame(200, $response->status(), "{$role} {$page}: ".$response->exception?->getMessage());
            }
            foreach ([...$closed, ...$admin] as $page) {
                $this->assertContains($this->actingAs($user)->get($page)->status(), [403, 404], "{$role} {$page}");
            }
        }

        $stranger = User::factory()->create(['role' => 'user']);
        foreach ([...$this->databasePages(), ...$viewer, ...$manager] as $page) {
            $this->assertContains($this->actingAs($stranger)->get($page)->status(), [403, 404], "stranger {$page}");
        }
    }

    public function test_the_first_page_of_a_database_shows_each_role_its_part(): void
    {
        $this->artisan('mario:metrics')->assertSuccessful();
        $this->actingAs($this->admin)->get('/databases/mt_shop/usage?range=7d')->assertRedirect('/databases/mt_shop?range=7d');
        $this->get('/databases/mt_shop')->assertSee('Largest tables')->assertSee('Last backup')->assertSee('Where the time goes');
        $this->get('/dashboard')->assertSee('Processor and memory')->assertSee('Busiest databases');

        $this->actingAs($this->member('viewer'))->get('/databases/mt_shop')->assertSee('Where the time goes')->assertDontSee('Last backup');
        $this->actingAs($this->member('anonymized'))->get('/databases/mt_shop')->assertSee('Largest tables')->assertDontSee('Where the time goes')->assertDontSee('To look at')->assertDontSee('Last backup');

        // The dashboard of a person is about their databases, not about the server.
        $this->database('mt_hidden');
        $this->get('/dashboard')->assertOk()->assertDontSee('Processor and memory')->assertDontSee('mt_hidden');
        $this->actingAs(User::factory()->create(['role' => 'user']))->get('/dashboard')->assertOk()->assertDontSee('Busiest databases')->assertDontSee('mt_shop');
    }

    public function test_the_anonymized_role_never_sees_a_real_value(): void
    {
        $user = $this->member('anonymized');
        $email = (string) $this->server->value('SELECT email FROM mt_shop.customers WHERE id = 1');
        $this->assertNotSame('', $email);

        foreach (['/databases/mt_shop/tables/customers', '/databases/mt_shop/tables/customers/row?key='.RowKey::encode(['id' => 1])] as $page) {
            $this->actingAs($this->admin)->get($page)->assertSee($email);
            $this->actingAs($user)->get($page)->assertOk()->assertDontSee($email);
        }
        $this->actingAs($user)->get('/databases/mt_shop/tables/customers?filter[0][c]=email&filter[0][o]=eq&filter[0][v]='.urlencode($email))->assertDontSee($email.'</');
        // Asked for as it is, the file of the whole database has personal data replaced all the same.
        $this->actingAs($user)->post('/databases/mt_shop/export')->assertRedirect('/tasks/'.($id = Task::query()->where('kind', 'download')->sole()->id));
        foreach (['/databases/mt_shop/tables/customers/export?format=csv', "/tasks/{$id}/download"] as $file) {
            $body = $this->actingAs($user)->get($file)->assertOk()->streamedContent();
            $body = str_starts_with($body, "\x1f\x8b") ? gzdecode($body) : $body;
            $this->assertStringContainsString('customers', $file.$body);
            $this->assertStringNotContainsString($email, $body, $file);
        }
        $this->assertSame([], array_values(array_filter(Browser::for($this->admin, $this->shop)->masked() ? ['masked'] : [])));
    }
}
