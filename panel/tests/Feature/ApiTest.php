<?php

namespace Tests\Feature;

use App\Access\ApiTokens;
use App\MariaDb\Sessions;
use App\Models\Database;
use App\Models\User;
use App\Monitor\SlowQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PDO;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * The API with a token, as a script would use it.
 */
class ApiTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
        $this->admin = User::factory()->create(['email' => 'admin@example.org', 'role' => 'admin']);
    }

    /** @param  array<string, mixed>  $limits */
    private function token(User $user, array $limits = []): static
    {
        $this->app->make('auth')->forgetGuards();

        return $this->withToken(app(ApiTokens::class)->create($user, ['name' => 'script', ...$limits])->plainTextToken);
    }

    public function test_the_document_lists_every_route_and_no_other(): void
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/') && ! str_starts_with((string) $route->getName(), 'api.docs') && $route->getName() !== 'api.openapi') {
                foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                    $routes[] = strtolower($method).' /'.$route->uri();
                }
            }
        }
        $documented = [];
        $path = '';
        foreach (file(resource_path('openapi/openapi.yaml')) ?: [] as $line) {
            if (preg_match('#^  (/api/\S*):#', $line, $match) === 1) {
                $path = $match[1];
            } elseif ($path !== '' && preg_match('#^    (get|post|put|patch|delete):#', $line, $match) === 1) {
                $documented[] = "{$match[1]} {$path}";
            }
        }
        // PUT and PATCH, or PUT and POST, that do the same: one of the two is documented.
        $missing = array_filter(array_diff($routes, $documented), fn (string $route): bool => ! (str_starts_with($route, 'put ') && in_array('patch '.substr($route, 4), $documented, true)) && ! ($route === 'post /api/databases/{database}/backups/upload'));

        $this->assertSame([], array_values($missing), 'Not in the document');
        $this->assertSame([], array_values(array_diff($documented, $routes)), 'Not there');
    }

    public function test_a_script_sets_up_a_database_and_uses_it(): void
    {
        $this->token($this->admin);
        $made = $this->postJson('/api/databases/provision', ['name' => 'mt_api', 'networks' => ['127.0.0.1'], 'user' => ['name' => 'mt_api_app'], 'backups' => true])->assertCreated()
            ->assertJsonPath('data.database.name', 'mt_api')->assertJsonPath('data.user.databases.mt_api', 'full')->json('data');
        $this->assertSame('mt_api_app', $made['env']['DB_USERNAME']);
        $this->assertSame('/etc/ssl/certs/ca-certificates.crt', $made['env']['MYSQL_ATTR_SSL_CA']);

        $app = new PDO('mysql:host=127.0.0.1;port='.config('mario.engine.port').';dbname=mt_api', 'mt_api_app', $made['connection']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $app->exec('CREATE TABLE notes (id INT AUTO_INCREMENT PRIMARY KEY, body VARCHAR(100) NOT NULL)');

        $this->postJson('/api/databases/mt_api/tables/notes/rows', ['values' => ['body' => 'first']])->assertCreated();
        $this->getJson('/api/databases/mt_api/tables/notes/rows')->assertOk()->assertJsonPath('data.0.values.body', 'first');
        $this->postJson('/api/databases/mt_api/query', ['sql' => 'SELECT COUNT(*) AS n FROM notes'])->assertOk();

        $task = $this->postJson('/api/databases/mt_api/backups')->assertAccepted()->json('task.id');
        $backup = $this->getJson("/api/tasks/{$task}")->assertOk()->assertJsonPath('data.status', 'completed')->json('data.output.backup_id');
        $app->exec('DROP TABLE notes');
        $this->postJson('/api/databases/mt_api/restore', ['backup_id' => $backup])->assertAccepted();
        $this->assertSame('first', $app->query('SELECT body FROM notes')->fetchColumn());
        $app = null;

        $this->patchJson('/api/db-users/mt_api_app', ['max_statement_seconds' => 5, 'max_queries_per_hour' => 1000])->assertOk()->assertJsonPath('data.max_queries_per_hour', 1000);
        $this->deleteJson('/api/databases/mt_api')->assertNoContent();
    }

    public function test_a_token_stays_within_its_limits(): void
    {
        $shop = $this->shop();
        Database::query()->create(['name' => 'mt_other', 'kind' => 'database', 'access' => 'none']);

        $this->token($this->admin, ['ability' => 'read', 'databases' => ['mt_shop']]);
        $this->getJson('/api/databases')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/databases/mt_other')->assertNotFound();
        $this->getJson('/api/server/problems')->assertForbidden();
        $this->patchJson('/api/databases/mt_shop', ['note' => 'x'])->assertForbidden();
        // A token for reading asks with SQL, and changes nothing with it.
        $this->postJson('/api/databases/mt_shop/query', ['sql' => 'SELECT 1 AS n'])->assertOk();
        $before = $this->server->value('SELECT COUNT(*) FROM mt_shop.order_lines');
        $this->assertGreaterThanOrEqual(400, $this->postJson('/api/databases/mt_shop/query', ['sql' => 'DELETE FROM order_lines'])->status());
        $this->assertSame($before, $this->server->value('SELECT COUNT(*) FROM mt_shop.order_lines'));

        $this->token($this->admin, ['networks' => '203.0.113.0/24']);
        $this->getJson('/api/me')->assertForbidden();

        $this->token($this->admin, ['per_minute' => 2]);
        $this->getJson('/api/me')->assertOk();
        $this->getJson('/api/me')->assertOk();
        $this->getJson('/api/me')->assertTooManyRequests();
        $this->assertSame('mt_shop', $shop->name);
    }

    public function test_the_monitor_over_the_api(): void
    {
        $shop = $this->shop();
        $this->token($this->admin);
        $this->server->run('CREATE TABLE mt_shop.keyless (a INT)');
        $problems = $this->postJson('/api/databases/mt_shop/checkup')->assertOk()->json('data');
        $keyless = array_find($problems, fn (array $problem): bool => $problem['kind'] === 'no-primary-key');
        $this->assertNotNull($keyless);
        $this->patchJson("/api/databases/mt_shop/problems/{$keyless['id']}", ['ignored' => true])->assertOk()->assertJsonPath('data.ignored', true);
        $this->assertNotContains($keyless['id'], array_column($this->getJson('/api/databases/mt_shop/problems')->json('data'), 'id'));
        $this->assertContains($keyless['id'], array_column($this->getJson('/api/server/problems?state=ignored')->json('data'), 'id'));

        app(SlowQueries::class)->add([['connection' => 1, 'user' => 'mt_app', 'host' => '127.0.0.1', 'database' => 'mt_shop', 'sql' => 'SELECT * FROM customers WHERE id > 3', 'at' => now()->utc()->format('Y-m-d H:i:s'), 'ms' => 1200.0, 'lock_ms' => 0.0, 'sent' => 5, 'examined' => 900, 'affected' => 0]]);
        $slow = $this->getJson('/api/databases/mt_shop/slow-queries')->assertOk()->assertJsonPath('data.0.calls', 1)->json('data.0');
        $this->getJson("/api/databases/mt_shop/slow-queries/{$slow['digest']}")->assertOk()->assertJsonPath('data.slowest.ms', 1200);

        $this->patchJson('/api/databases/mt_shop/limits', ['max_query_seconds' => 90, 'alerts' => ['slow_per_hour' => 5]])->assertOk()->assertJsonPath('data.max_query_seconds', 90)->assertJsonPath('data.alerts.slow_per_hour', 5);
        $this->postJson('/api/databases/mt_shop/diagnose', ['user' => 'mt_nobody', 'address' => '203.0.113.7'])->assertOk()->assertJsonPath('data.ok', false);

        $busy = app(Sessions::class)->connect($shop, Sessions::READ);
        $id = (int) $busy->query('SELECT CONNECTION_ID()')->fetchColumn();
        $this->getJson('/api/server/connections')->assertOk();
        $this->deleteJson("/api/databases/mt_shop/connections/{$id}")->assertNoContent();
        $this->deleteJson('/api/databases/mt_shop/connections/999999999')->assertNotFound();

        foreach (['metrics', 'metrics?range=30d', 'sign-ins', 'log', 'settings', 'slow-queries'] as $page) {
            $this->getJson("/api/server/{$page}")->assertOk();
        }
        $this->patchJson('/api/server/settings', ['thresholds' => ['slow_seconds' => 2], 'limits' => ['max_connections' => 140]])->assertOk()->assertJsonPath('data.limits.max_connections.chosen', 140);
        $this->assertSame('140', (string) $this->server->value('SELECT @@max_connections'));
        $this->patchJson('/api/server/settings', ['limits' => ['max_connections' => null]])->assertOk();
    }
}
