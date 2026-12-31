<?php

namespace Tests\Feature;

use App\Browser\RowKey;
use App\MariaDb\Sessions;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Sync;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * What people do in the panel, form by form, on a real MariaDB.
 */
class PanelFlowsTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
        $this->admin = User::factory()->create(['email' => 'admin@example.org']);
        $this->as($this->admin);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function lastTask(): Task
    {
        $task = Task::query()->latest('id')->firstOrFail();
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);

        return $task;
    }

    private function server(string $user = 'mt_remote', string $grants = 'ALL'): Connection
    {
        $this->server->run("CREATE USER IF NOT EXISTS '{$user}'@'127.0.0.1' IDENTIFIED BY 'remote-password-1'");
        $this->server->run("GRANT {$grants} ON `mt\\_%`.* TO '{$user}'@'127.0.0.1'");

        $this->post('/connections', ['provider' => 'mariadb', 'name' => 'Old server', 'host' => '127.0.0.1', 'port' => config('mario.engine.port'), 'username' => $user, 'password' => 'remote-password-1', 'tls' => 'off'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Old server works.');

        return Connection::query()->where('name', 'Old server')->sole();
    }

    public function test_a_database_and_its_user_are_ready_in_one_form(): void
    {
        $form = ['name' => 'mt_shop', 'user' => 'new', 'user_name' => 'mt_app', 'user_scope' => 'full', 'access' => 'list', 'networks' => "127.0.0.1 # this test\n203.0.113.0/24", 'backups' => '1'];

        $this->post('/databases', ['name' => 'Not valid!'] + $form)->assertSessionHasErrors('name');
        $this->post('/databases', ['name' => 'mysql'] + $form)->assertSessionHasErrors('name');
        $this->post('/databases', ['user_name' => ''] + $form)->assertSessionHasErrors('user_name');
        $this->post('/databases', ['user_name' => 'has space'] + $form)->assertSessionHasErrors('user_name');
        $this->post('/databases', ['networks' => '10.0.0.300'] + $form)->assertSessionHasErrors('networks');
        $this->assertSame(0, Database::query()->count());

        $this->post('/databases', $form)->assertSessionHasNoErrors()->assertRedirect('/databases/mt_shop/connect');
        $new = session('new_db_user');
        $this->assertSame('mt_app', $new['name']);
        $this->get('/databases/mt_shop/connect')->assertOk()->assertSee($new['password'])->assertSee('DB_DATABASE=mt_shop');
        $this->get('/databases/mt_shop/connect')->assertOk()->assertDontSee($new['password']);

        $pdo = $this->signIn('mt_app', $new['password'], 'mt_shop');
        $this->assertNotNull($pdo);
        $pdo->exec('CREATE TABLE notes (id INT PRIMARY KEY)');
        $this->assertTrue(Database::query()->sole()->plan->enabled);
        $this->assertSame(0, AuditLog::query()->where('properties', 'like', '%'.$new['password'].'%')->count());

        // Off the list, an address has no account to sign in with. This server always has one.
        $this->assertContains('203.0.113.0/255.255.255.0', $this->hosts('mt_app'));
        $this->put('/databases/mt_shop/access', ['access' => 'list', 'networks' => '198.51.100.7'])->assertSessionHasNoErrors();
        $this->assertContains('198.51.100.7', $this->hosts('mt_app'));
        $this->assertNotContains('203.0.113.0/255.255.255.0', $this->hosts('mt_app'));
        $this->assertNotNull($this->signIn('mt_app', $new['password'], 'mt_shop'));
    }

    public function test_a_copy_is_made_downloaded_uploaded_and_restored(): void
    {
        $shop = $this->shop();
        $this->post('/databases/mt_shop/backups', ['note' => 'Before the release', 'verify' => '1'])->assertSessionHasNoErrors();
        $this->lastTask();
        $backup = Backup::query()->sole();
        $this->assertSame('Before the release', $backup->note);
        $this->assertNotNull($backup->verified_at);

        $response = $this->get("/backups/{$backup->id}/download")->assertOk();
        $dump = $response->streamedContent();
        $this->assertSame($backup->sha256, hash('sha256', $dump));

        // Uploaded in two pieces, like the browser does. A piece out of its place is refused.
        $id = (string) Str::uuid();
        $half = intdiv(strlen($dump), 2);
        $piece = fn (string $part, int $offset): array => ['upload' => $id, 'offset' => $offset, 'total' => strlen($dump), 'name' => 'shop.sql.gz', 'piece' => UploadedFile::fake()->createWithContent('piece', $part)];
        $this->postJson('/databases/mt_shop/backups/upload', $piece(substr($dump, 0, $half), 0))->assertOk()->assertJson(['received' => $half]);
        $this->postJson('/databases/mt_shop/backups/upload', $piece(substr($dump, $half), $half + 1))->assertUnprocessable();
        $url = $this->postJson('/databases/mt_shop/backups/upload', $piece(substr($dump, $half), $half))->assertOk()->json('url');
        $uploaded = Backup::query()->latest('id')->firstOrFail();
        $this->assertSame(route('backups.show', $uploaded), $url);
        $this->get($url)->assertOk()->assertSee('Uploaded');

        // Restored, over a database that changed.
        $this->sql($shop, 'DELETE FROM order_lines');
        $this->post("/databases/mt_shop/restore/{$uploaded->id}", ['what' => 'all'])->assertSessionHasErrors('confirm');
        $this->post("/databases/mt_shop/restore/{$uploaded->id}", ['what' => 'some', 'confirm' => 'mt_shop'])->assertSessionHasErrors('tables');
        $this->post("/databases/mt_shop/restore/{$uploaded->id}", ['what' => 'all', 'confirm' => 'mt_shop'])->assertSessionHasNoErrors();
        $this->lastTask();
        $this->assertSame(3, (int) $this->server->value('SELECT COUNT(*) FROM mt_shop.order_lines'));

        $this->post("/backups/{$backup->id}/restore-new", ['name' => 'mt_look'])->assertSessionHasNoErrors();
        $this->lastTask();
        $this->assertSame(3, (int) $this->server->value('SELECT COUNT(*) FROM mt_look.customers'));

        $this->delete("/backups/{$uploaded->id}")->assertRedirect('/databases/mt_shop/backups');
        $this->assertModelMissing($uploaded);
    }

    public function test_a_schedule_is_saved_and_runs(): void
    {
        $shop = $this->shop();
        $rules = [['every' => 'daily', 'at' => '03:00', 'keep_days' => '7'], ['every' => 'weekly', 'at' => '04:00', 'day' => '7', 'keep_days' => '90'], ['every' => '', 'at' => '04:00', 'day' => '1', 'keep_days' => '']];

        $this->put('/databases/mt_shop/plan', ['enabled' => '1', 'rules' => [['every' => 'daily', 'at' => '25:00', 'keep_days' => '7']]])->assertSessionHasErrors();
        $this->put('/databases/mt_shop/plan', ['enabled' => '1', 'keep_local' => '1', 'rules' => $rules])->assertSessionHasNoErrors();
        $plan = $shop->fresh()->plan;
        $this->assertCount(2, $plan->rules);

        $this->travelTo($plan->next()->addMinute());
        $this->artisan('mario:tasks')->assertSuccessful();
        $this->artisan('mario:tasks')->assertSuccessful();
        $backup = Backup::query()->sole();
        $this->assertSame('scheduled', $backup->kind);
        $this->assertEqualsWithDelta(7, now()->diffInDays($backup->expires_at), 0.1);
    }

    public function test_a_schedule_asks_what_its_frequency_needs(): void
    {
        $shop = $this->shop();
        $save = fn (array ...$rules) => $this->put('/databases/mt_shop/plan', ['enabled' => '1', 'keep_local' => '1', 'rules' => $rules]);

        // As the form sends them: a minute for every hour, a time for the others, and a number with its unit.
        $save(
            ['every' => 'hourly', 'minute' => '5', 'keep' => '12', 'unit' => 'hours'],
            ['every' => '6h', 'at' => '02:30', 'keep' => '3', 'unit' => 'days'],
            ['every' => 'weekly', 'at' => '04:00', 'day' => '7', 'keep' => '2', 'unit' => 'months'],
            ['every' => '', 'keep' => '14', 'unit' => 'days'],
        )->assertSessionHasNoErrors();
        $this->assertSame([
            ['every' => 'hourly', 'at' => '00:05', 'keep_days' => 1, 'keep_hours' => 12],
            ['every' => '6h', 'at' => '02:30', 'keep_days' => 3],
            ['every' => 'weekly', 'at' => '04:00', 'day' => 7, 'keep_days' => 60],
        ], $shop->fresh()->plan->rules);

        $save(['every' => 'hourly', 'minute' => '75', 'keep' => '12', 'unit' => 'hours'])->assertSessionHasErrors('rules.0.minute');
        $save(['every' => 'daily', 'at' => '03:00', 'keep' => '', 'unit' => 'days'])->assertSessionHasErrors('rules.0.keep_days');
        $save(['every' => 'daily', 'at' => '03:00', 'keep' => '200', 'unit' => 'months'])->assertSessionHasErrors('rules.0.keep_days');

        // What was typed is still there, in the unit it was typed in.
        $this->from('/databases/mt_shop/backups')->followingRedirects()->put('/databases/mt_shop/plan', ['enabled' => '1', 'rules' => [['every' => 'daily', 'at' => '03:00', 'keep' => '200', 'unit' => 'months']]])
            ->assertOk()->assertSee('from 1 hour to 10 years')->assertSee('value="200"', false)->assertSee('<option value="months" selected>', false);

        // Twelve hours are twelve hours, not a day.
        $this->travelTo(now()->startOfHour()->addMinutes(6));
        $save(['every' => 'hourly', 'minute' => '5', 'keep' => '12', 'unit' => 'hours']);
        $shop->fresh()->plan->forceFill(['last_due_at' => now()->subHour()])->save();
        $this->artisan('mario:tasks')->assertSuccessful();
        $this->assertEqualsWithDelta(12, now()->diffInHours(Backup::query()->sole()->expires_at), 0.1);
    }

    public function test_how_long_a_copy_is_kept_has_a_unit(): void
    {
        $shop = $this->shop();
        $store = Connection::create(['name' => 'Storage box', 'provider' => 'sftp', 'endpoint' => 'sftp://example.org']);
        $plan = ['enabled' => '1', 'connection_id' => $store->id, 'rules' => [['every' => 'daily', 'at' => '03:00', 'keep' => '7', 'unit' => 'days']]];

        $this->put('/databases/mt_shop/plan', $plan + ['remote_keep' => '3', 'remote_keep_unit' => 'months'])->assertSessionHasNoErrors();
        $this->assertSame(90, $shop->fresh()->plan->remote_keep_days);
        $this->get('/databases/mt_shop/backups')->assertOk()->assertSee('name="remote_keep" value="3"', false);
        $this->put('/databases/mt_shop/plan', $plan + ['remote_keep' => '', 'remote_keep_unit' => 'months'])->assertSessionHasNoErrors();
        $this->assertNull($shop->fresh()->plan->remote_keep_days);
        $this->put('/databases/mt_shop/plan', $plan + ['remote_keep' => '200', 'remote_keep_unit' => 'months'])->assertSessionHasErrors('remote_keep');

        $this->post('/databases/mt_shop/backups', ['keep' => '2', 'keep_unit' => 'weeks'])->assertSessionHasNoErrors();
        $this->lastTask();
        $this->assertEqualsWithDelta(14, now()->diffInDays(Backup::query()->sole()->expires_at), 0.1);
    }

    public function test_deleting_a_database_keeps_a_last_copy(): void
    {
        $this->shop();
        $this->delete('/databases/mt_shop', ['backup' => '1'])->assertSessionHasErrors('confirm');
        $this->delete('/databases/mt_shop', ['backup' => '1', 'confirm' => 'mt_shop'])->assertSessionHasNoErrors();

        $this->assertStringContainsString('The database is deleted', $this->lastTask()->message);
        $this->assertSame(0, Database::query()->count());
        $this->assertFalse(in_array('mt_shop', $this->server->column('SHOW DATABASES'), true));
        $backup = Backup::query()->sole();
        $this->assertSame('mt_shop', $backup->database_name);
        $this->get('/backups/history')->assertOk()->assertSee('mt_shop');

        // And from that copy it comes back.
        $this->post("/backups/{$backup->id}/restore-new", ['name' => 'mt_shop'])->assertSessionHasNoErrors();
        $this->lastTask();
        $this->assertSame(3, (int) $this->server->value('SELECT COUNT(*) FROM mt_shop.customers'));
    }

    public function test_databases_come_from_and_go_to_another_server(): void
    {
        $this->shop('mt_old');
        $old = $this->server();
        $this->get("/transfers/new?connection={$old->id}")->assertOk()->assertSee('mt_old');

        $this->post('/transfers', ['direction' => 'import', 'connection_id' => $old->id, 'remote_database' => 'mt_old', 'new_database' => 'mt_new'])->assertSessionHasNoErrors();
        $this->lastTask();
        $this->assertSame(3, (int) $this->server->value('SELECT COUNT(*) FROM mt_new.customers'));

        // Back there, without personal data, again and again.
        $this->post('/transfers', ['direction' => 'export', 'connection_id' => $old->id, 'remote_database' => 'mt_away', 'database' => 'mt_new', 'anonymize' => '1', 'repeat' => '1', 'every' => '1', 'unit' => 'days', 'interval_minutes' => '1440'])->assertSessionHasNoErrors();
        $this->lastTask();
        $this->assertSame(3, (int) $this->server->value('SELECT COUNT(*) FROM mt_away.customers'));
        $this->assertSame(0, (int) $this->server->value("SELECT COUNT(*) FROM mt_away.customers WHERE email = 'ada.rossi@posta.it'"));
        $sync = Sync::query()->sole();
        $this->get('/transfers')->assertOk()->assertSee('Old server');
        $this->get('/transfers/servers')->assertOk()->assertSee('Old server');

        // Another place, and whole: what one ticks and what one does not both count.
        $form = ['options' => '1', 'every' => '2', 'unit' => 'days', 'interval_minutes' => '2880', 'remote_database' => 'mt_far', 'tables_only' => '1'];
        $this->put("/syncs/{$sync->id}", ['remote_database' => ''] + $form)->assertSessionHasErrors('remote_database');
        $this->put("/syncs/{$sync->id}", $form)->assertSessionHasNoErrors();
        $sync->refresh();
        $this->assertSame(['mt_far', false, true, true, 2880], [$sync->remote_database, $sync->anonymize, $sync->tables_only, $sync->enabled, $sync->interval_minutes]);
        // Pausing it changes nothing else.
        $this->put("/syncs/{$sync->id}", ['enabled' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['mt_far', true, false], [$sync->refresh()->remote_database, $sync->tables_only, $sync->enabled]);
        $this->put("/syncs/{$sync->id}", ['enabled' => '1', 'options' => '1', 'anonymize' => '1', 'remote_database' => 'mt_away', 'interval_minutes' => '1440'])->assertSessionHasNoErrors();
        $sync->refresh();

        $this->sql(Database::query()->where('name', 'mt_new')->sole(), "INSERT INTO countries VALUES ('ES', 'Spain')");
        $this->travelTo($sync->next_run_at->addMinute());
        $this->artisan('mario:tasks')->assertSuccessful();
        $this->assertSame(4, (int) $this->server->value('SELECT COUNT(*) FROM mt_away.countries'));

        $this->delete("/connections/{$old->id}")->assertSessionHasErrors('connection');
        $this->assertModelExists($old);
    }

    public function test_a_mirror_of_a_database_of_this_server_from_the_page_of_the_mirrors(): void
    {
        $this->shop();
        $this->get('/mirrors/new?connection=here')->assertOk()->assertSee('mt_shop');
        $this->post('/mirrors', ['name' => 'mt_copy', 'source' => 'nothing'])->assertSessionHasErrors('source');
        $this->post('/mirrors', ['name' => 'mt_copy', 'source' => 'mt_shop', 'rules' => [['every' => 'daily', 'at' => '05:00', 'keep_days' => '14']]])
            ->assertSessionHasNoErrors()->assertRedirect('/databases/mt_copy/mirror');
        $this->lastTask();

        $this->assertSame('mt_shop', Database::query()->where('name', 'mt_copy')->sole()->mirror->sourceLabel());
        $this->get('/mirrors')->assertOk()->assertSee('mt_copy')->assertSee('Up to date')->assertSee('1 version');
        $this->get('/databases/mt_copy/mirror')->assertOk()->assertSee('Every day at 05:00, kept for 14 days')->assertSee('and keep each version for');
    }

    public function test_a_mirror_of_another_server(): void
    {
        $this->shop('mt_old');
        $old = $this->server(grants: 'SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES');

        $this->post('/mirrors', ['name' => 'mt_copy', 'connection_id' => $old->id, 'remote_database' => 'mt_old', 'anonymize' => '1', 'rules' => [['every' => 'daily', 'at' => '05:00', 'keep_days' => '14']]])
            ->assertSessionHasNoErrors()->assertRedirect('/databases/mt_copy/mirror');
        $this->lastTask();

        $this->assertSame(3, (int) $this->server->value('SELECT COUNT(*) FROM mt_copy.customers'));
        $this->assertSame(0, (int) $this->server->value("SELECT COUNT(*) FROM mt_copy.customers WHERE last_name = 'Rossi'"));
        $this->get('/databases/mt_copy/mirror')->assertOk()->assertSeeInOrder(['mt_old', 'on Old server', 'personal data replaced']);
        $this->assertSame('mt_old on Old server', Database::query()->where('name', 'mt_copy')->sole()->mirror->sourceLabel());

        // Nobody writes in a mirror, admins included.
        $this->get('/databases/mt_copy/tables/customers')->assertOk()->assertDontSee('New row')->assertSee('this database is a mirror')->assertDontSee('data-grid-data', false);
        $status = (string) $this->server->value('SELECT status FROM mt_copy.customers WHERE id = 1');
        $this->assertGreaterThanOrEqual(400, $this->patchJson('/databases/mt_copy/tables/customers/rows', ['changes' => [['key' => RowKey::encode(['id' => '1']), 'cells' => [['column' => 'status', 'was' => $status, 'value' => 'blocked']]]]])->status());
        $this->assertSame($status, (string) $this->server->value('SELECT status FROM mt_copy.customers WHERE id = 1'));
        $this->post('/databases/mt_copy/sql', ['sql' => 'DELETE FROM customers'])->assertOk()->assertSee('denied');
        $this->assertSame(3, (int) $this->server->value('SELECT COUNT(*) FROM mt_copy.customers'));
    }

    public function test_rows_change_from_the_browser(): void
    {
        $this->shop();
        $this->post('/databases/mt_shop/tables', ['name' => 'people', 'id' => '1', 'columns' => [['name' => 'name', 'type' => 'varchar(60)'], ['name' => 'born', 'type' => 'date', 'nullable' => '1'], ['name' => '', 'type' => 'varchar(255)']]])
            ->assertSessionHasNoErrors()->assertRedirect('/databases/mt_shop/tables/people/structure');

        $csv = UploadedFile::fake()->createWithContent('people.csv', "name,born\nAda,1815-12-10\nGrace,\n");
        $this->post('/databases/mt_shop/tables/people/import', ['file' => $csv, 'mode' => 'insert', 'empty_is_null' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([['id' => 1, 'name' => 'Ada', 'born' => '1815-12-10'], ['id' => 2, 'name' => 'Grace', 'born' => null]], array_map(fn (array $row): array => ['id' => (int) $row['id']] + $row, $this->server->rows('SELECT * FROM mt_shop.people ORDER BY id')));

        // The page of the table has the keys the forms send back.
        preg_match_all('/name="keys\[\]" value="([^"]+)"/', (string) $this->get('/databases/mt_shop/tables/people')->assertOk()->getContent(), $keys);
        $this->assertCount(2, $keys[1]);
        $this->delete('/databases/mt_shop/tables/people/rows', ['keys' => [$keys[1][0]]])->assertSessionHasNoErrors()->assertSessionHas('status', 'Row deleted.');
        $this->assertSame(['Grace'], $this->server->column('SELECT name FROM mt_shop.people'));

        $this->assertStringContainsString("id,name,born\n2,Grace,", str_replace(["\r", '"'], '', $this->get('/databases/mt_shop/tables/people/export?format=csv')->assertOk()->streamedContent()));

        $this->post('/databases/mt_shop/tables/people/truncate', ['confirm' => 'people'])->assertSessionHasNoErrors();
        $this->delete('/databases/mt_shop/tables/people', ['confirm' => 'nope'])->assertSessionHasErrors('confirm');
        $this->delete('/databases/mt_shop/tables/people', ['confirm' => 'people'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $this->server->value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'mt_shop' AND TABLE_NAME = 'people'"));
    }

    public function test_values_change_in_the_grid(): void
    {
        $shop = $this->shop();
        $this->server->run("INSERT INTO mt_shop.log VALUES (NOW(), 'Hello')");
        $this->server->run("CREATE TABLE mt_shop.notes (id INT PRIMARY KEY, title VARCHAR(40) NOT NULL, body TEXT NULL, state ENUM('open','done') NOT NULL DEFAULT 'open', amount INT NULL, twice INT AS (amount * 2) VIRTUAL)");
        $this->server->run("INSERT INTO mt_shop.notes (id, title, body, amount) VALUES (1, 'One', '', 1), (2, 'Two', NULL, 2), (3, 'Three', REPEAT('long ', 60), 3)");
        $url = '/databases/mt_shop/tables/notes/rows';
        $row = fn (int $id): array => $this->server->rows("SELECT title, body, state, amount FROM mt_shop.notes WHERE id = {$id}")[0];
        $one = fn (string $column, ?string $was, ?string $value, int $id = 1): array => ['key' => RowKey::encode(['id' => (string) $id]), 'cells' => [['column' => $column, 'was' => $was, 'value' => $value]]];

        $this->get('/databases/mt_shop/tables/notes')->assertOk()->assertSee('data-grid-data', false)->assertSee('Edit this row')->assertSee('Double-click a value');

        // Many at once, each value as it was typed: spaces, an empty text and NULL are three things.
        $first = $one('title', 'One', ' Uno ');
        $first['cells'][] = ['column' => 'body', 'was' => '', 'value' => null];
        $first['cells'][] = ['column' => 'state', 'was' => 'open', 'value' => 'done'];
        $this->patchJson($url, ['changes' => [$first, $one('body', null, '', 2)]])->assertOk()->assertExactJson(['saved' => 2]);
        $this->assertSame(['title' => ' Uno ', 'body' => null, 'state' => 'done', 'amount' => '1'], $row(1));
        $this->assertSame('', $row(2)['body']);

        // The audit log says which table, never which values.
        $entry = AuditLog::query()->where('event', 'like', '%rows.change%')->sole();
        $this->assertStringContainsString('notes', (string) json_encode($entry->toArray()));
        $this->assertStringNotContainsString('Uno', (string) json_encode($entry->toArray()));

        // One that cannot go in keeps the others out.
        $good = $one('title', 'Two', 'Due', 2);
        foreach ([
            'somebody changed title in the meantime' => $one('title', 'One', 'Eins'),
            'Incorrect integer value' => $one('amount', '1', 'many'),
            'Data truncated' => $one('state', 'done', 'lost'),
            'is not in the table any more' => $one('title', 'Nine', 'Nove', 9),
            'too long to change from the grid' => $one('body', mb_substr(str_repeat('long ', 60), 0, 120), 'short', 3),
            'worked out by the server' => $one('twice', '2', '5'),
            'There is no column nope' => $one('nope', null, '5'),
        ] as $message => $bad) {
            $this->assertStringContainsString($message, (string) $this->patchJson($url, ['changes' => [$good, $bad]])->assertUnprocessable()->json('message'));
            $this->assertSame('Two', $row(2)['title'], $message);
        }
        $this->patchJson($url, ['changes' => []])->assertUnprocessable();

        // The form of the row keeps the spaces too, of a value nobody touched as well.
        $form = (string) $this->get('/databases/mt_shop/tables/notes/edit?key='.RowKey::encode(['id' => '1']))->assertOk()->assertSee('Save this row?')->getContent();
        preg_match('/name="version" value="([^"]+)"/', $form, $version);
        $this->put($url, ['key' => RowKey::encode(['id' => '1']), 'version' => $version[1], 'v' => ['1', ' Uno ', '', 'done', '7']])->assertSessionHasNoErrors();
        $this->assertSame([' Uno ', '7'], [$row(1)['title'], $row(1)['amount']]);

        // Without a key there is nothing to tell the rows apart; a view is not a table.
        $this->get('/databases/mt_shop/tables/log')->assertOk()->assertSee('no primary key')->assertDontSee('data-grid-data', false);
        $this->patchJson('/databases/mt_shop/tables/log/rows', ['changes' => [$one('id', '1', '2')]])->assertUnprocessable();
        $this->patchJson('/databases/mt_shop/tables/best_customers/rows', ['changes' => [$one('id', '1', '2')]])->assertUnprocessable();

        // A table that cannot take changes back: one row at a time.
        $this->server->run('CREATE TABLE mt_shop.old (id INT PRIMARY KEY, title VARCHAR(40)) ENGINE=MyISAM');
        $this->server->run("INSERT INTO mt_shop.old VALUES (1, 'One'), (2, 'Two')");
        $this->patchJson('/databases/mt_shop/tables/old/rows', ['changes' => [$one('title', 'One', 'Uno'), $one('title', 'Two', 'Due', 2)]])->assertUnprocessable()->assertSee('one row at a time');
        $this->patchJson('/databases/mt_shop/tables/old/rows', ['changes' => [$one('title', 'One', 'Uno')]])->assertOk();
        $this->assertSame(['Uno', 'Two'], $this->server->column('SELECT title FROM mt_shop.old ORDER BY id'));

        // An editor changes them. Who only reads is told so, and refused.
        $this->as(User::factory()->asUser([$shop->id => 'editor'])->create());
        $this->patchJson($url, ['changes' => [$one('amount', '2', '20', 2)]])->assertOk();
        $this->assertSame('20', $row(2)['amount']);
        $this->as(User::factory()->asUser([$shop->id => 'viewer'])->create());
        $this->get('/databases/mt_shop/tables/notes')->assertOk()->assertSee('your role in this database only reads it')->assertDontSee('data-grid-data', false);
        $this->patchJson($url, ['changes' => [$good]])->assertForbidden();
        $this->assertSame('Two', $row(2)['title']);
    }

    public function test_each_role_does_what_it_is_for(): void
    {
        $shop = $this->shop();
        $this->shop('mt_other');
        $row = "INSERT INTO countries VALUES ('ES', 'Spain')";
        $people = [];
        foreach (['anonymized', 'viewer', 'editor', 'manager'] as $role) {
            $people[$role] = User::factory()->asUser([$shop->id => $role])->create();
        }

        // An editor changes rows, not tables; a viewer nothing.
        $this->as($people['viewer'])->post('/databases/mt_shop/sql', ['sql' => $row])->assertOk()->assertSee('denied');
        $this->as($people['editor'])->post('/databases/mt_shop/sql', ['sql' => $row])->assertOk()->assertSee('1 row changed');
        $this->post('/databases/mt_shop/sql', ['sql' => 'DROP TABLE log'])->assertOk()->assertSee('denied');
        $this->post('/databases/mt_shop/sql', ['sql' => 'SELECT * FROM mt_other.customers'])->assertOk()->assertSee('denied');
        $this->post('/databases/mt_shop/tables', ['name' => 'nope'])->assertForbidden();
        $this->as($people['anonymized'])->post('/databases/mt_shop/sql', ['sql' => 'SELECT 1'])->assertForbidden();

        // Copies, access, settings: a manager's work. Where copies go: an admin's.
        foreach (['viewer', 'editor', 'anonymized'] as $role) {
            $this->as($people[$role]);
            $this->post('/databases/mt_shop/backups')->assertForbidden();
            $this->put('/databases/mt_shop/access', ['access' => 'any'])->assertForbidden();
            $this->put('/databases/mt_shop/settings', ['note' => 'x'])->assertForbidden();
        }
        $this->as($people['manager'])->post('/databases/mt_shop/backups')->assertSessionHasNoErrors();
        $this->put('/databases/mt_shop/access', ['access' => 'list', 'networks' => '203.0.113.7'])->assertSessionHasNoErrors();
        $this->put('/databases/mt_shop/settings', ['note' => 'Hello', 'limit_value' => '1', 'limit_unit' => 'GB'])->assertSessionHasNoErrors();
        $this->assertNull($shop->fresh()->size_limit);
        $this->delete('/databases/mt_shop', ['confirm' => 'mt_shop'])->assertForbidden();

        // Another database is not even there.
        $this->get('/databases/mt_other')->assertNotFound();
        $copy = Backup::query()->sole();
        $this->as($people['viewer'])->get("/backups/{$copy->id}/download")->assertNotFound();
        foreach (['/connections', '/transfers', '/settings/users', '/audit-log', '/updates'] as $page) {
            $this->get($page)->assertForbidden();
        }
    }

    public function test_the_limit_of_a_database_stops_what_adds_rows(): void
    {
        $shop = $this->shop();
        $this->post('/databases/mt_shop/access/users', ['name' => 'mt_app', 'scope' => 'full'])->assertSessionHasNoErrors();
        $password = session('new_db_user')['password'];
        $this->put('/databases/mt_shop/access', ['access' => 'list', 'networks' => '127.0.0.1']);
        $this->assertSame(1, $this->signIn('mt_app', $password, 'mt_shop')->exec("INSERT INTO countries VALUES ('ES', 'Spain')"));

        $shop->forceFill(['size_limit' => 1000])->save();
        $this->artisan('mario:metrics')->assertSuccessful();
        $this->assertTrue($shop->fresh()->over_limit);
        $pdo = $this->signIn('mt_app', $password, 'mt_shop');
        $this->assertSame(1, $pdo->exec("DELETE FROM countries WHERE code = 'ES'"));
        try {
            $pdo->exec("INSERT INTO countries VALUES ('PT', 'Portugal')");
            $this->fail('A row went in over the limit.');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('denied', $e->getMessage());
        }

        $this->put('/databases/mt_shop/settings', ['limit_value' => '1', 'limit_unit' => 'GB'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->signIn('mt_app', $password, 'mt_shop')->exec("INSERT INTO countries VALUES ('PT', 'Portugal')"));
    }

    private function sql(Database $database, string $sql): void
    {
        app(Sessions::class)->connect($database, Sessions::FULL)->exec($sql);
    }
}
