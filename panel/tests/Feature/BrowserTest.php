<?php

namespace Tests\Feature;

use App\Access\DatabaseRole;
use App\Browser\Browser;
use App\Browser\Console;
use App\Browser\CsvImport;
use App\Browser\Diagram;
use App\Browser\Export;
use App\Browser\RowKey;
use App\Browser\Rows;
use App\Browser\Statements;
use App\Browser\Structure;
use App\MariaDb\EngineException;
use App\MariaDb\Sessions;
use App\Models\Database;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * The data browser: rows, structure, the SQL console and exports, on a real MariaDB.
 */
class BrowserTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private Database $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
        $this->shop = $this->shop();
    }

    private function as(DatabaseRole $role): Browser
    {
        return new Browser($this->shop->refresh(), $role, app(Sessions::class));
    }

    private function rows(DatabaseRole $role = DatabaseRole::Editor): Rows
    {
        return new Rows($this->as($role));
    }

    public function test_a_page_of_rows_sorted_searched_and_filtered(): void
    {
        $rows = $this->rows();
        $page = $rows->page('customers', ['per' => 2]);
        $this->assertSame([2, 3, true, ['id']], [count($page['rows']), $page['total'], $page['more'], $page['identity']]);
        $this->assertSame('Ada', $page['rows'][0]['cells']['first_name']['value']);

        $names = fn (array $query): array => array_map(fn (array $row): ?string => $row['cells']['first_name']['value'], $rows->page('customers', $query)['rows']);
        $this->assertSame(['Luc', 'Eva', 'Ada'], $names(['sort' => 'first_name', 'dir' => 'desc']));
        $this->assertSame(['Ada'], $names(['q' => 'posta.it']));
        $this->assertSame([], $names(['q' => '%']));
        $this->assertSame(['Luc', 'Eva'], $names(['filters' => [['c' => 'tax_code', 'o' => 'null', 'v' => null]]]));
        $this->assertSame(['Ada', 'Eva'], $names(['filters' => [['c' => 'country_code', 'o' => 'in', 'v' => 'IT, DE']]]));
        $this->assertSame(['Eva'], $names(['filters' => [['c' => 'last_name', 'o' => 'contains', 'v' => "O'Hara"], ['c' => 'id', 'o' => 'gte', 'v' => '3']]]));
        // Things that are not columns or operators are left out, not run.
        $this->assertCount(3, $names(['sort' => 'id; DROP TABLE log', 'filters' => [['c' => 'x', 'o' => 'eq', 'v' => '1'], ['c' => 'id', 'o' => 'OR 1', 'v' => '1']]]));

        $this->assertSame([10, '0x89504E470D0A1A0A00FF'], [$rows->page('products', [])['rows'][0]['cells']['picture']['bytes'], $rows->page('products', [])['rows'][0]['cells']['picture']['value']]);
        $this->assertNull($rows->page('log', [])['rows'][0]['key']);
        $this->assertCount(2, $rows->page('best_customers', [])['rows']);
    }

    public function test_rows_are_added_changed_and_deleted(): void
    {
        $rows = $this->rows();
        $key = $rows->insert('customers', ['first_name' => 'Zoë', 'last_name' => '', 'email' => 'zoe@example.org', 'phone' => null, 'country_code' => 'IT', 'created_at' => ['function' => 'now']]);
        $row = $rows->find('customers', (string) $key);
        $this->assertSame(['Zoë', '', null, 'active'], array_map(fn (string $c): ?string => $row['cells'][$c]['value'], ['first_name', 'last_name', 'phone', 'status']));

        $new = $rows->update('customers', (string) $key, ['id' => '77', 'first_name' => 'Zoe'], $row['version']);
        $this->assertSame('Zoe', $rows->find('customers', $new)['cells']['first_name']['value']);
        $this->assertSame(['id' => '77'], RowKey::decode($new, ['id']));

        // Somebody else saved in the meantime.
        try {
            $rows->update('customers', $new, ['first_name' => 'Late'], $row['version']);
            $this->fail('It wrote over a change it had not seen.');
        } catch (ValidationException) {
        }

        foreach ([['price_with_vat' => '1'], ['nothing' => '1']] as $values) {
            try {
                $rows->update('products', RowKey::encode(['id' => '1']), $values);
                $this->fail('It accepted '.key($values));
            } catch (ValidationException) {
            }
        }

        $this->assertSame(1, $rows->delete('customers', [$new]));
        // Nothing goes when one of them cannot.
        try {
            $rows->delete('countries', [RowKey::encode(['code' => 'IT']), RowKey::encode(['code' => 'FR'])]);
            $this->fail('A country with customers is gone.');
        } catch (EngineException $e) {
            $this->assertStringContainsString('foreign key', $e->getMessage());
        }
        $this->assertSame('3', $this->server->value('SELECT COUNT(*) FROM mt_shop.countries'));
    }

    public function test_every_type_can_be_written_and_read_back(): void
    {
        (new Console($this->as(DatabaseRole::Manager)))->run("CREATE TABLE t (id BINARY(4) PRIMARY KEY, bits BIT(6), place POINT, doc JSON, ref UUID, ip INET6, blobs BLOB, sets SET('a','b'), n DECIMAL(8,2) NULL, d DATE NULL)");
        $rows = $this->rows();
        $key = $rows->insert('t', ['id' => '0x00FF10AB', 'bits' => '101010', 'place' => 'POINT(9.19 45.46)', 'doc' => '{"a":[1,"è"]}', 'ref' => ['function' => 'uuid'], 'ip' => '2001:db8::1', 'blobs' => '0x0001', 'sets' => 'a,b', 'n' => '', 'd' => '2026-02-28']);
        $page = $rows->page('t', []);
        $cells = $rows->find('t', (string) $page['rows'][0]['key'])['cells'];

        $this->assertNotNull($key);
        $this->assertSame(['0x00FF10AB', '101010', 'POINT(9.19 45.46)', '{"a":[1,"è"]}', '2001:db8::1', '0x0001', 'a,b', null, '2026-02-28'],
            array_map(fn (string $c): ?string => $cells[$c]['value'], ['id', 'bits', 'place', 'doc', 'ip', 'blobs', 'sets', 'n', 'd']));
        $this->assertSame("\x00\x01", $rows->cell('t', (string) $page['rows'][0]['key'], 'blobs'));
        $this->assertSame(1, $rows->delete('t', [(string) $page['rows'][0]['key']]));
    }

    public function test_who_may_only_see_anonymized_data_finds_nothing_else(): void
    {
        $rows = $this->rows(DatabaseRole::Anonymized);
        $page = $rows->page('customers', []);
        $text = json_encode($page['rows']);
        foreach (['Ada', 'Rossi', 'posta.it', 'RSSDAA', 'tok_live', '333 123', '1980-01-01'] as $real) {
            $this->assertStringNotContainsString($real, (string) $text);
        }
        $this->assertSame('active', $page['rows'][0]['cells']['status']['value']);

        // Searching and sorting would tell what is hidden.
        $this->assertSame(0, $rows->page('customers', ['q' => 'ada.rossi'])['total']);
        $this->assertSame(3, $rows->page('customers', ['filters' => [['c' => 'email', 'o' => 'eq', 'v' => 'ada.rossi@posta.it']]])['total']);
        $this->assertNull($rows->page('customers', ['sort' => 'last_name'])['sort']);

        $masked = $page['rows'][0]['cells']['email']['value'];
        $this->assertSame($masked, $rows->find('customers', (string) $page['rows'][0]['key'])['cells']['email']['value']);
        $this->assertSame($masked, $rows->page('orders', [])['rows'][0]['cells']['customer_email']['value']);
        $this->assertNull($rows->cell('products', RowKey::encode(['id' => '1']), 'picture'));

        // A view gives nothing away either.
        $this->assertStringNotContainsString('posta.it', (string) json_encode($rows->page('best_customers', [])['rows']));

        $out = '';
        (new Export($this->as(DatabaseRole::Anonymized)))->table('customers', 'csv', [], false, function (string $chunk) use (&$out): void {
            $out .= $chunk;
        });
        $this->assertStringNotContainsString('posta.it', $out);
        $this->assertStringContainsString((string) $masked, $out);

        foreach ([fn () => $rows->insert('log', ['message' => 'x']), fn () => (new Console($this->as(DatabaseRole::Anonymized)))->run('SELECT 1')] as $forbidden) {
            try {
                $forbidden();
                $this->fail('It could.');
            } catch (EngineException|HttpException) {
            }
        }
    }

    public function test_the_structure_can_be_changed(): void
    {
        $structure = new Structure($this->as(DatabaseRole::Manager));
        $structure->createTable(['name' => 'reviews', 'id' => true, 'timestamps' => true, 'comment' => "What people's think", 'columns' => [
            ['name' => 'customer_id', 'type' => 'int unsigned', 'nullable' => true, 'default_kind' => 'null'],
            ['name' => 'stars', 'type' => 'tinyint', 'default' => '5'],
            ['name' => 'ref', 'type' => 'uuid', 'default_kind' => 'expression', 'default' => 'uuid()'],
        ]]);
        $structure = new Structure($this->as(DatabaseRole::Manager));
        $structure->addColumn('reviews', ['name' => 'body text', 'type' => 'varchar(500)', 'default_kind' => 'value', 'default' => "it's", 'comment' => 'c', 'after' => 'id']);
        $structure->addForeignKey('reviews', ['column' => 'customer_id', 'to' => 'customers', 'to_column' => 'id', 'on_delete' => 'cascade', 'on_update' => 'cascade']);
        $structure->addIndex('reviews', ['type' => 'index', 'columns' => ['stars', 'customer_id']]);

        $browser = $this->as(DatabaseRole::Manager);
        $columns = $browser->schema()->columns('reviews');
        $this->assertSame(['id', 'body text', 'customer_id', 'stars', 'ref', 'created_at', 'updated_at'], array_keys($columns));
        $this->assertSame(["'it''s'", 'uuid()'], [$columns['body text']['default'], $columns['ref']['default']]);
        $this->assertSame('customers', $browser->schema()->outgoing('reviews')[0]['to']);
        $this->assertArrayHasKey('reviews_stars_customer_id_index', $browser->schema()->indexes('reviews'));

        (new Structure($browser))->changeColumn('reviews', 'body text', ['name' => 'body', 'type' => 'text', 'nullable' => true, 'default_kind' => 'null']);
        $this->assertSame('reviews2', (new Structure($this->as(DatabaseRole::Manager)))->updateTable('reviews', ['name' => 'reviews2', 'comment' => '']));
        $structure = new Structure($this->as(DatabaseRole::Manager));
        $structure->dropForeignKey('reviews2', 'reviews_customer_id_foreign');
        $structure->dropIndex('reviews2', 'reviews_stars_customer_id_index');
        $structure->dropColumn('reviews2', 'body');
        $this->assertSame('OK', $structure->maintain('reviews2', 'analyze'));
        $structure->truncate('log');
        $structure->dropTable('reviews2');
        $structure->dropTable('best_customers');
        $this->assertSame('0', $this->server->value('SELECT COUNT(*) FROM mt_shop.log'));
        $this->assertArrayNotHasKey('reviews2', $this->as(DatabaseRole::Manager)->schema()->tables());

        foreach (['int) DROP', "enum('a', b)", 'varchar(9); SELECT 1', ''] as $type) {
            try {
                $structure->addColumn('log', ['name' => 'x', 'type' => $type]);
                $this->fail("It accepted {$type}");
            } catch (ValidationException) {
            }
        }
        try {
            (new Structure($this->as(DatabaseRole::Editor)))->truncate('log');
            $this->fail('An editor changed the structure.');
        } catch (EngineException) {
        }
    }

    public function test_the_console_runs_with_the_rights_of_the_role(): void
    {
        $run = fn (DatabaseRole $role, string $sql, bool $readOnly = false): array => (new Console($this->as($role)))->run($sql, readOnly: $readOnly);

        $results = $run(DatabaseRole::Viewer, "SELECT id, email AS e FROM customers ORDER BY id; -- all\nSELECT NULL, 0x00FF");
        $this->assertSame([['id', 'e'], 3, [null, '0x00FF']], [$results[0]['columns'], count($results[0]['rows']), $results[1]['rows'][0]]);
        $this->assertStringContainsString('denied', (string) $run(DatabaseRole::Viewer, 'DELETE FROM log')[0]['error']);
        $this->assertSame(3, $run(DatabaseRole::Editor, 'DELETE FROM log')[0]['affected']);
        $this->assertNotNull($run(DatabaseRole::Editor, 'DROP TABLE log')[0]['error']);
        $this->assertNotNull($run(DatabaseRole::Manager, 'DROP TABLE log', true)[0]['error']);
        $this->assertNull($run(DatabaseRole::Manager, 'DROP TABLE log')[0]['error']);

        $results = $run(DatabaseRole::Manager, 'SELECT 1; SELECT nope; SELECT 2');
        $this->assertCount(2, $results);
        $this->assertStringContainsString('nope', (string) $results[1]['error']);

        $results = $run(DatabaseRole::Manager, "DELIMITER $$\nCREATE PROCEDURE two() BEGIN SELECT 'a;b'; SELECT 2; END$$\nDELIMITER ;\nCALL two();");
        $this->assertSame([null, null, null], array_column($results, 'error'));
        $this->assertSame('a;b', $results[1]['rows'][0][0]);

        config(['mario.browser.query_rows' => 10]);
        $result = $run(DatabaseRole::Viewer, 'SELECT seq FROM (SELECT 1 AS seq UNION ALL SELECT 2) a, customers b, customers c')[0];
        $this->assertSame([10, true], [count($result['rows']), $result['more']]);
        $this->assertSame([10, true], array_values(array_intersect_key(array_map(fn ($v) => is_array($v) ? count($v) : $v, $run(DatabaseRole::Viewer, 'SELECT b.id FROM customers b, customers c, customers d LIMIT 20')[0]), ['rows' => 1, 'more' => 1])));

        config(['mario.browser.query_seconds' => 1]);
        app(Sessions::class)->close();
        $slow = $run(DatabaseRole::Viewer, 'SELECT SLEEP(5)');
        $this->assertLessThan(3, $slow[0]['seconds']);
    }

    public function test_statements_are_split_and_their_values_taken_out(): void
    {
        $this->assertSame(["SELECT ';', \"a;b\", `c;d`", 'SELECT 2 -- x ; y', "/* ; */ SELECT 'it''s; \\'fine'"], Statements::split("SELECT ';', \"a;b\", `c;d`;;\n SELECT 2 -- x ; y\n;/* ; */ SELECT 'it''s; \\'fine';  -- nothing\n"));
        $this->assertSame('UPDATE users SET email = ?, n = ? WHERE id2 = ?', Statements::redact("UPDATE users /* why */ SET email = 'ada@posta.it',\n n = 4.5 WHERE id2 = 0xFF"));
        $this->assertTrue(Statements::changes('/* x */ (DELETE FROM a)'));
        $this->assertFalse(Statements::changes("-- hi\nselect 1"));
    }

    public function test_exports_and_a_csv_that_comes_back(): void
    {
        $export = function (string $table, string $format, array $query = [], bool $anonymize = false): string {
            $out = '';
            (new Export($this->as(DatabaseRole::Manager)))->table($table, $format, $query, $anonymize, function (string $chunk) use (&$out): void {
                $out .= $chunk;
            });

            return $out;
        };

        $csv = $export('customers', 'csv', ['q' => 'O\'Hara']);
        $this->assertStringContainsString("3,Eva,Müller-O'Hara,eva@beispiel.de,,,DE,,blocked,0,tok_live_eva,{},", $csv);
        $json = json_decode($export('products', 'json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([1, '12.50', "Cap; the \\ \"red\" one\n(second line)", '0x89504e470d0a1a0a00ff'], [$json[0]['id'], $json[0]['price'], $json[0]['name'], $json[0]['picture']]);
        $this->assertStringNotContainsString('posta.it', $export('customers', 'json', [], true));

        $sql = $export('products', 'sql');
        $console = new Console($this->as(DatabaseRole::Manager));
        $before = $this->server->rows('SELECT * FROM mt_shop.products');
        $console->run('SET foreign_key_checks = 0; DELETE FROM products');
        $this->assertSame([null], array_values(array_unique(array_column($console->run($sql), 'error'))));
        $this->assertSame($before, $this->server->rows('SELECT * FROM mt_shop.products'));

        $import = new CsvImport($this->as(DatabaseRole::Editor));
        $file = tempnam(sys_get_temp_dir(), 'mt');
        file_put_contents($file, "\xEF\xBB\xBFCode;Name\nES;\"Spain; \"\"hot\"\"\"\nPT;Portugal\n");
        $this->assertSame(2, $import->run('countries', $file));
        $this->assertSame('Spain; "hot"', $this->server->value("SELECT name FROM mt_shop.countries WHERE code = 'ES'"));
        try {
            file_put_contents($file, "code,name\nGR,Greece\nES,Again\n");
            $import->run('countries', $file);
            $this->fail('A duplicate went in.');
        } catch (EngineException $e) {
            $this->assertStringContainsString('Row 2', $e->getMessage());
        }
        $this->assertNull($this->server->value("SELECT name FROM mt_shop.countries WHERE code = 'GR'"));
        $this->assertSame(2, $import->run('countries', $file, 'update'));
        $this->assertSame('Again', $this->server->value("SELECT name FROM mt_shop.countries WHERE code = 'ES'"));
        unlink($file);
    }

    public function test_the_diagram_has_every_table_and_line(): void
    {
        $diagram = (new Diagram)->layout($this->as(DatabaseRole::Anonymized)->schema()->outline());
        $this->assertCount(7, $diagram['nodes']);
        $this->assertCount(5, $diagram['edges']);
        $this->assertSame(1, count(array_filter($diagram['nodes'], fn (array $node): bool => $node['kind'] === 'view')));
    }

    public function test_a_mirror_cannot_be_written_whatever_the_role(): void
    {
        $this->shop->forceFill(['kind' => Database::KIND_MIRROR])->save();
        $browser = $this->as(DatabaseRole::Manager);
        $this->assertFalse($browser->writes());
        $this->assertNotNull((new Console($browser))->run('DELETE FROM log')[0]['error']);
        $this->expectException(EngineException::class);
        (new Rows($browser))->insert('log', ['message' => 'x']);
    }
}
