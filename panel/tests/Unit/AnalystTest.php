<?php

namespace Tests\Unit;

use App\Monitor\Analyst;
use App\Monitor\Finding;
use App\Monitor\Shape;
use App\Monitor\Threats;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the monitor understands of the queries of an application, without a server.
 */
class AnalystTest extends TestCase
{
    private float $clock = 0;

    public function test_queries_that_differ_by_their_values_are_one(): void
    {
        $shape = Shape::of("SELECT * FROM `orders` WHERE customer_id = 7 AND status IN ('paid', 'sent') -- note\n LIMIT 20");
        $this->assertSame('SELECT * FROM `orders` WHERE customer_id = ? AND status IN (…) LIMIT ?', $shape->text);
        $this->assertSame(['orders'], $shape->tables);
        $this->assertSame($shape->digest, Shape::of("select * from orders  where customer_id = -12 and status in ('x') limit 5;")->digest);
        $this->assertNotSame($shape->digest, Shape::of('SELECT * FROM orders WHERE customer = 7')->digest);

        // Many rows at once, however many, are not the same as one row at a time.
        $many = Shape::of("INSERT INTO t (a, b) VALUES (2, 'it''s'), (3, '\\'y')");
        $this->assertSame($many->digest, Shape::of("INSERT INTO t (a, b) VALUES (1, 'x'), (2, 'y'), (3, 'z')")->digest);
        $this->assertNotSame($many->digest, Shape::of("INSERT INTO t (a, b) VALUES (1, 'x')")->digest);
        $this->assertSame(['orders', 'customers'], Shape::of('SELECT 1 FROM shop.orders o JOIN `customers` c ON c.id = o.customer_id')->tables);
        $this->assertSame(['equal' => ['customer_id'], 'range' => ['total'], 'order' => ['id']], Shape::of('SELECT * FROM `o` WHERE `o`.`customer_id` = 3 AND total > 10 ORDER BY `id` DESC LIMIT 3')->lookups());
        $this->assertSame([], Shape::of('SELECT * FROM o WHERE a = 3 OR b = 4')->lookups()['equal']);
    }

    public function test_the_relation_loaded_row_by_row(): void
    {
        $analyst = new Analyst;
        $this->say($analyst, 'select * from `orders` order by `id` desc limit 25', sent: 25, examined: 25);
        for ($i = 1; $i <= 25; $i++) {
            $this->say($analyst, "select * from `customers` where `customers`.`id` = '".($i * 3)."' limit 1");
        }
        $analyst->finish();

        [$finding] = $analyst->findings();
        $this->assertSame('n-plus-one', $finding->kind);
        $this->assertSame('error', $finding->level);
        $this->assertStringContainsString('25 times for customers', $finding->detail);
        $this->assertStringContainsString('each row of orders', $finding->detail);
        $this->assertStringContainsString("Order::with('customer')", $finding->advice);
        $this->assertSame(1, $analyst->requestCount);
        $this->assertSame(26, $analyst->requests()[0]['count']);
        $this->assertSame(24, $analyst->requests()[0]['repeats']);
    }

    public function test_the_children_of_each_row_and_what_is_not_an_n_plus_one(): void
    {
        $analyst = new Analyst;
        $this->say($analyst, 'select * from `posts`', sent: 6);
        for ($i = 1; $i <= 6; $i++) {
            $this->say($analyst, "select * from `blog_comments` where `blog_comments`.`post_id` = {$i} and `blog_comments`.`post_id` is not null");
        }
        // Another request: the same query with the same value, and a table read in pieces.
        $this->clock += 5000;
        for ($i = 1; $i <= 8; $i++) {
            $this->say($analyst, "select * from `settings` where `key` = 'theme'");
        }
        $this->clock += 5000;
        for ($i = 1; $i <= 8; $i++) {
            $this->say($analyst, 'select * from `logs` where `id` > '.($i * 1000).' order by `id` limit 1000', sent: 1000, examined: 1000);
        }
        // The same query, once in each of many requests.
        for ($i = 1; $i <= 30; $i++) {
            $this->clock += 5000;
            $this->say($analyst, "select * from `users` where `id` = {$i} limit 1");
        }
        $analyst->finish();

        $found = $this->byKind($analyst);
        $this->assertSame(['n-plus-one', 'repeated'], array_keys($found));
        $this->assertStringContainsString("Post::with('blogComments')", $found['n-plus-one']->advice);
        $this->assertSame('warning', $found['n-plus-one']->level);
        $this->assertStringContainsString('settings', $found['repeated']->title);
        $this->assertSame(33, $analyst->requestCount);
    }

    public function test_writes_one_by_one_scans_and_queries_that_read_too_much(): void
    {
        $analyst = new Analyst;
        for ($i = 1; $i <= 40; $i++) {
            $this->say($analyst, "insert into `items` (`order_id`, `sku`) values (1, 'A{$i}')", affected: 1);
        }
        $this->say($analyst, "SELECT id FROM orders WHERE customer_email = 'a@example.org' AND status = 'paid' ORDER BY created_at", sent: 2, examined: 250_000);
        $this->say($analyst, "SELECT id FROM products WHERE name LIKE '%lamp%'", sent: 3, examined: 9000);
        $this->say($analyst, 'SELECT * FROM products ORDER BY RAND() LIMIT 3', sent: 3, examined: 9000);
        $this->say($analyst, 'SELECT * FROM orders ORDER BY id LIMIT 20 OFFSET 80000', sent: 20, examined: 80_020);
        $this->say($analyst, 'SELECT * FROM events', sent: 60_000, examined: 60_000);
        $this->say($analyst, 'DELETE FROM sessions', examined: 40, affected: 40);
        $this->say($analyst, 'START TRANSACTION');
        $this->clock += 14_000;
        $this->say($analyst, 'COMMIT');
        $analyst->finish();

        $found = $this->byKind($analyst);
        ksort($found);
        $this->assertSame(['deep-offset', 'leading-wildcard', 'no-index', 'no-limit', 'no-where', 'random-order', 'row-by-row'], array_keys($found));
        $this->assertSame('ALTER TABLE `orders` ADD INDEX (`customer_email`, `status`, `created_at`)', $found['no-index']->data['fix']);
        $this->assertSame('error', $found['no-index']->level);
        $this->assertStringContainsString('One request sent 40 separate INSERT', $found['row-by-row']->detail);
        $this->assertSame('insert into `items` (`order_id`, `sku`) values (…)', $analyst->queries()[0]['calls'] === 40 ? $analyst->queries()[0]['shape'] : '');
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function statements(): iterable
    {
        yield 'always true' => ["SELECT * FROM users WHERE name = '' OR '1'='1'", 'sql-injection'];
        yield 'always true, numbers' => ['SELECT * FROM users WHERE id = 5 or 1=1', 'sql-injection'];
        yield 'the end commented out' => ["SELECT * FROM users WHERE name = 'admin' -- ' AND password = 'x'", 'sql-injection'];
        yield 'union' => ['SELECT id, title FROM posts WHERE id = 1 UNION SELECT 1, version()', 'sql-injection'];
        yield 'catalogue' => ['SELECT id, title FROM posts WHERE id = 1 UNION SELECT 1, table_name FROM information_schema.tables', 'sql-injection'];
        yield 'time' => ['SELECT * FROM posts WHERE id = 1 AND SLEEP(5)', 'sql-injection'];
        yield 'file' => ["SELECT '<?php' INTO OUTFILE '/var/www/x.php'", 'sql-injection'];
        yield 'as a value' => ["select * from `posts` where `slug` = '\\' OR \\'1\\'=\\'1'", 'attack-attempt'];
        yield 'union as a value' => ["select * from `posts` where `id` = '1 UNION ALL SELECT null,null-- -'", 'attack-attempt'];
        yield 'password in clear' => ["SELECT * FROM users WHERE email = 'a@b.c' AND password = 'segreto99'", 'plain-password'];
        yield 'password in clear, written' => ["insert into `users` (`email`, `password`) values ('a@b.c', 'segreto99')", 'plain-password'];
        yield 'password hashed' => ["insert into `users` (`email`, `password`) values ('a@b.c', '\$2y\$12\$abcdefghijklmnopqrstuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuu')", null];
        yield 'none' => ['select * from `users` where 0 = 1 and `users`.`id` is not null', null];
        yield 'all' => ['SELECT * FROM users WHERE 1=1 AND id = 3', null];
        yield 'two conditions' => ['SELECT * FROM users WHERE a = 1 OR b = 1', null];
        yield 'a real union' => ['(SELECT id FROM a WHERE x = 1) UNION (SELECT id FROM b WHERE y = 2)', null];
        yield 'a comment of a tool' => ['SELECT * FROM users WHERE id = 3 /* app:UserController */', null];
        yield 'a text that talks about it' => ["select * from `posts` where `title` = 'The student union selected a new president'", null];
    }

    #[DataProvider('statements')]
    public function test_attacks_and_secrets(string $sql, ?string $kind): void
    {
        $found = Threats::in(['user' => 'app', 'host' => '203.0.113.7', 'sql' => $sql], Shape::of($sql));
        $this->assertSame($kind === null ? [] : [$kind], array_map(fn (Finding $finding): string => $finding->kind, $found));
        foreach ($found as $finding) {
            $this->assertStringNotContainsString('segreto99', (string) json_encode($finding->toArray()));
        }
    }

    public function test_secrets_are_covered_before_a_statement_is_shown(): void
    {
        $this->assertSame("UPDATE users SET password = '•••', name = 'Ada' WHERE api_token = '•••'", Threats::mask("UPDATE users SET password = 'one', name = 'Ada' WHERE api_token = 'two'"));
        $this->assertSame("insert into `users` (`name`, `remember_token`) values ('Ada', '•••'), ('Bob', '•••')", Threats::mask("insert into `users` (`name`, `remember_token`) values ('Ada', 'x'), ('Bob', 'y')"));
        $this->assertSame('SELECT * FROM `tokens` WHERE id = 5', Threats::mask('SELECT * FROM `tokens` WHERE id = 5'));
    }

    /** @return array<string, Finding> */
    private function byKind(Analyst $analyst): array
    {
        $found = [];
        foreach ($analyst->findings() as $finding) {
            $found[$finding->kind] ??= $finding;
        }

        return $found;
    }

    private function say(Analyst $analyst, string $sql, float $ms = 1, int $sent = 1, int $examined = 1, int $affected = 0): void
    {
        $this->clock += $ms + 1;
        $at = 1_800_000_000_000 + $this->clock;
        $analyst->add(['at' => gmdate('Y-m-d H:i:s', intdiv((int) $at, 1000)).sprintf('.%06d', fmod($at, 1000) * 1000), 'user' => 'app', 'host' => '203.0.113.7', 'ms' => $ms, 'lock_ms' => 0, 'sent' => $sent, 'examined' => $examined, 'affected' => $affected, 'database' => 'shop', 'sql' => $sql, 'thread' => 7]);
    }
}
