<?php

/*
 * What the local demo holds: databases with believable rows, their users, people of the panel with
 * different roles, a schedule with a week of copies, an anonymized mirror, an SFTP destination that
 * really receives them, and a server to import from. Everything runs for real through the panel's own
 * classes; only the 30 days of usage before now are generated, because a demo has no past.
 *
 * Run inside the demo (see Dockerfile). Running it again starts over.
 */

use App\Access\DbUsers;
use App\Copies\Connections;
use App\MariaDb\Databases;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\Metrics\DatabaseMetrics;
use App\Models\Backup;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\PanelSetting;
use App\Models\Problem;
use App\Models\SavedQuery;
use App\Models\SlowQuery;
use App\Models\Sync;
use App\Models\Task;
use App\Models\User;
use App\Monitor\Checkup;
use App\Monitor\Recorder;
use App\Monitor\ServerCheckup;
use App\Monitor\SlowLog;
use App\Monitor\SlowQueries;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\MarioFirewall;
use App\Tasks\Tasks;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../panel/vendor/autoload.php';
$app = require __DIR__.'/../panel/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('demo')) {
    fwrite(STDERR, "This deletes and fills databases: it runs in the demo only (APP_ENV=demo).\n");
    exit(1);
}

config(['queue.default' => 'sync']);
mt_srand(42);
$faker = Faker\Factory::create('en_US');
$faker->seed(42);
$server = app(Server::class);
$say = function (string $line): void { echo $line.PHP_EOL; };

// --- Start over ---------------------------------------------------------------------------------
foreach (['shop', 'shop_dev', 'blog', 'crm', 'analytics', 'legacy_archive'] as $name) {
    $server->run('DROP DATABASE IF EXISTS '.$name);
}
foreach (['shop_app', 'shop_reports', 'blog', 'crm_sync', 'old_agency', 'developers'] as $name) {
    app(App\MariaDb\AccountSync::class)->dropUser($name);
}
$server->run('DROP DATABASE IF EXISTS legacy_shop');
$server->run("DROP USER IF EXISTS 'legacy'@'127.0.0.1'");

// --- People -------------------------------------------------------------------------------------
$person = fn (string $email, string $name, string $role): User => User::query()->create(['email' => $email, 'name' => $name, 'password' => bcrypt('mario-demo'), 'role' => $role]);
$demo = $person('demo@mario.test', 'Demo Admin', 'admin');
$marta = $person('marta@agency.test', 'Marta Rossi', 'user');
$paolo = $person('paolo@agency.test', 'Paolo Verdi', 'user');
auth()->login($demo);

// --- Databases ----------------------------------------------------------------------------------
$create = fn (string $name, string $note, array $networks = [], string $access = 'list', ?int $limit = null): Database => app(Databases::class)->create(['name' => $name, 'note' => $note, 'access' => $access, 'networks' => $networks, 'size_limit' => $limit], $demo);
$fill = function (Database $database, string $table, array $columns, int $rows, callable $row): void {
    $pdo = app(Sessions::class)->connect($database, Sessions::FULL);
    $marks = '('.implode(', ', array_fill(0, count($columns), '?')).')';
    foreach (array_chunk(range(1, $rows), 200) as $chunk) {
        $values = array_merge(...array_map(fn (int $i): array => array_values($row($i)), $chunk));
        $pdo->prepare('INSERT INTO `'.$table.'` (`'.implode('`, `', $columns).'`) VALUES '.implode(', ', array_fill(0, count($chunk), $marks)))->execute($values);
    }
};
$tables = function (Database $database, string $sql): void {
    $pdo = app(Sessions::class)->connect($database, Sessions::FULL);
    foreach (App\Browser\Statements::split($sql) as $statement) {
        $pdo->exec($statement);
    }
};
$when = fn (int $days): string => Carbon::now()->subMinutes(mt_rand(5, $days * 1440))->format('Y-m-d H:i:s');

$shop = $create('shop', 'The shop, in production', ['203.0.113.24' => 'web server', '203.0.113.25' => 'queue workers', '198.51.100.0/24' => 'office'], limit: 2 * 1024 ** 3);
$tables($shop, <<<'SQL'
CREATE TABLE countries (code CHAR(2) PRIMARY KEY, name VARCHAR(80) NOT NULL);
CREATE TABLE customers (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, first_name VARCHAR(60) NOT NULL, last_name VARCHAR(60) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, phone VARCHAR(30) NULL, city VARCHAR(80) NULL, country_code CHAR(2) NOT NULL, birth_date DATE NULL, status ENUM('active','blocked','guest') NOT NULL DEFAULT 'active', newsletter TINYINT(1) NOT NULL DEFAULT 0, preferences JSON NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY customers_name (last_name, first_name), CONSTRAINT customers_country FOREIGN KEY (country_code) REFERENCES countries (code)) COMMENT 'People who bought something';
CREATE TABLE categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED NULL, name VARCHAR(80) NOT NULL, CONSTRAINT categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE SET NULL);
CREATE TABLE products (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED NOT NULL, sku VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(190) NOT NULL, description TEXT NULL, price DECIMAL(10,2) NOT NULL, stock INT NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, FULLTEXT KEY products_text (name, description), CONSTRAINT products_category FOREIGN KEY (category_id) REFERENCES categories (id));
CREATE TABLE orders (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id BIGINT UNSIGNED NOT NULL, number VARCHAR(20) NOT NULL UNIQUE, status ENUM('new','paid','shipped','cancelled') NOT NULL DEFAULT 'new', total DECIMAL(10,2) NOT NULL DEFAULT 0, shipping_address VARCHAR(255) NULL, note TEXT NULL, placed_at DATETIME NOT NULL, KEY orders_placed (placed_at), CONSTRAINT orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE);
CREATE TABLE order_lines (order_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL DEFAULT 1, price DECIMAL(10,2) NOT NULL, PRIMARY KEY (order_id, product_id), CONSTRAINT lines_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE, CONSTRAINT lines_product FOREIGN KEY (product_id) REFERENCES products (id));
CREATE TABLE payments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NOT NULL, method ENUM('card','paypal','transfer') NOT NULL, card_last4 CHAR(4) NULL, amount DECIMAL(10,2) NOT NULL, paid_at DATETIME NOT NULL, CONSTRAINT payments_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE);
CREATE TABLE sessions (id CHAR(40) PRIMARY KEY, customer_id BIGINT UNSIGNED NULL, ip_address VARCHAR(45) NULL, user_agent TEXT NULL, last_activity INT NOT NULL);
CREATE VIEW best_customers AS SELECT c.id, c.first_name, c.last_name, c.email, COUNT(o.id) AS orders, SUM(o.total) AS spent FROM customers c JOIN orders o ON o.customer_id = c.id WHERE o.status <> 'cancelled' GROUP BY c.id, c.first_name, c.last_name, c.email;
SQL);
$countries = ['IT' => 'Italy', 'FR' => 'France', 'DE' => 'Germany', 'ES' => 'Spain', 'NL' => 'Netherlands', 'PT' => 'Portugal', 'AT' => 'Austria', 'BE' => 'Belgium'];
$fill($shop, 'countries', ['code', 'name'], count($countries), fn (int $i): array => [array_keys($countries)[$i - 1], array_values($countries)[$i - 1]]);
$fill($shop, 'customers', ['first_name', 'last_name', 'email', 'phone', 'city', 'country_code', 'birth_date', 'status', 'newsletter', 'preferences', 'created_at'], 4200, function (int $i) use ($faker, $countries, $when): array {
    [$first, $last] = [$faker->firstName(), $faker->lastName()];

    return [$first, $last, strtolower(preg_replace('/[^A-Za-z]/', '', $first).'.'.preg_replace('/[^A-Za-z]/', '', $last)).$i.'@example.com', mt_rand(1, 4) === 1 ? null : $faker->numerify('+39 3## ### ####'), $faker->city(), array_rand($countries), $faker->dateTimeBetween('-75 years', '-18 years')->format('Y-m-d'), ['active', 'active', 'active', 'active', 'guest', 'blocked'][mt_rand(0, 5)], mt_rand(0, 1), json_encode(['theme' => ['light', 'dark'][mt_rand(0, 1)], 'language' => ['it', 'en', 'fr', 'de'][mt_rand(0, 3)]]), $when(700)];
});
$categories = ['Kitchen', 'Garden', 'Lighting', 'Textiles', 'Cookware', 'Tableware', 'Pots', 'Lamps', 'Blankets'];
$fill($shop, 'categories', ['parent_id', 'name'], 9, fn (int $i): array => [$i <= 4 ? null : [1, 1, 2, 3, 4][$i - 5], $categories[$i - 1]]);
$nouns = ['Copper pan', 'Terracotta pot', 'Linen apron', 'Oak board', 'Glass carafe', 'Desk lamp', 'Wool blanket', 'Stoneware bowl', 'Cast-iron grill', 'Herb planter', 'Espresso cup', 'Bread knife'];
$fill($shop, 'products', ['category_id', 'sku', 'name', 'description', 'price', 'stock', 'created_at'], 320, fn (int $i): array => [mt_rand(1, 9), sprintf('MR-%04d', $i), $nouns[$i % 12].' '.['small', 'medium', 'large', 'set of 4'][$i % 4], $faker->sentence(14), mt_rand(490, 18900) / 100, mt_rand(0, 240), $when(800)]);
$fill($shop, 'orders', ['customer_id', 'number', 'status', 'total', 'shipping_address', 'note', 'placed_at'], 9600, fn (int $i): array => [mt_rand(1, 4200), sprintf('2026-%06d', $i), ['new', 'paid', 'shipped', 'shipped', 'shipped', 'cancelled'][mt_rand(0, 5)], mt_rand(990, 42000) / 100, $faker->streetAddress().', '.$faker->city(), mt_rand(1, 9) === 1 ? 'Ring at '.$faker->lastName().', second floor' : null, $when(365)]);
$fill($shop, 'order_lines', ['order_id', 'product_id', 'quantity', 'price'], 19200, fn (int $i): array => [intdiv($i - 1, 2) + 1, ($i % 2) * 160 + mt_rand(1, 160), mt_rand(1, 4), mt_rand(490, 18900) / 100]);
$fill($shop, 'payments', ['order_id', 'method', 'card_last4', 'amount', 'paid_at'], 7800, fn (int $i): array => [$i, ['card', 'card', 'paypal', 'transfer'][$i % 4], $i % 4 < 2 ? sprintf('%04d', mt_rand(0, 9999)) : null, mt_rand(990, 42000) / 100, $when(365)]);
$fill($shop, 'sessions', ['id', 'customer_id', 'ip_address', 'user_agent', 'last_activity'], 900, fn (int $i): array => [sha1((string) $i), mt_rand(1, 4200), $faker->ipv4(), $faker->userAgent(), time() - mt_rand(0, 86400)]);

$blog = $create('blog', 'Company blog, WordPress', ['203.0.113.40' => 'blog server']);
$tables($blog, <<<'SQL'
CREATE TABLE wp_users (ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_login VARCHAR(60) NOT NULL, user_email VARCHAR(100) NOT NULL, display_name VARCHAR(250) NOT NULL, user_registered DATETIME NOT NULL);
CREATE TABLE wp_posts (ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_author BIGINT UNSIGNED NOT NULL, post_title TEXT NOT NULL, post_content LONGTEXT NOT NULL, post_status VARCHAR(20) NOT NULL DEFAULT 'publish', post_date DATETIME NOT NULL, KEY post_author (post_author));
CREATE TABLE wp_comments (comment_ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, comment_post_ID BIGINT UNSIGNED NOT NULL, comment_author TINYTEXT NOT NULL, comment_author_email VARCHAR(100) NOT NULL, comment_content TEXT NOT NULL, comment_date DATETIME NOT NULL, KEY comment_post_ID (comment_post_ID));
SQL);
$fill($blog, 'wp_users', ['user_login', 'user_email', 'display_name', 'user_registered'], 12, fn (int $i): array => [$faker->userName(), $faker->safeEmail(), $faker->name(), $when(900)]);
$fill($blog, 'wp_posts', ['post_author', 'post_title', 'post_content', 'post_date'], 480, fn (int $i): array => [mt_rand(1, 12), rtrim($faker->sentence(6), '.'), $faker->paragraphs(6, true), $when(900)]);
$fill($blog, 'wp_comments', ['comment_post_ID', 'comment_author', 'comment_author_email', 'comment_content', 'comment_date'], 2600, fn (int $i): array => [mt_rand(1, 480), $faker->name(), $faker->safeEmail(), $faker->sentence(18), $when(600)]);

$crm = $create('crm', 'Contacts and deals', ['198.51.100.0/24' => 'office', '2001:db8:20::/48' => 'VPN']);
$tables($crm, <<<'SQL'
CREATE TABLE companies (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, vat_number VARCHAR(20) NULL, website VARCHAR(190) NULL);
CREATE TABLE contacts (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT UNSIGNED NOT NULL, name VARCHAR(190) NOT NULL, email VARCHAR(190) NOT NULL, mobile VARCHAR(30) NULL, CONSTRAINT contacts_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE);
CREATE TABLE deals (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id INT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, stage ENUM('lead','proposal','won','lost') NOT NULL DEFAULT 'lead', amount DECIMAL(12,2) NOT NULL, closes_on DATE NULL, CONSTRAINT deals_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE);
SQL);
$fill($crm, 'companies', ['name', 'vat_number', 'website'], 340, fn (int $i): array => [$faker->company(), $faker->numerify('IT###########'), 'https://'.$faker->domainName()]);
$fill($crm, 'contacts', ['company_id', 'name', 'email', 'mobile'], 1250, fn (int $i): array => [mt_rand(1, 340), $faker->name(), $faker->safeEmail(), $faker->numerify('+39 3## ### ####')]);
$fill($crm, 'deals', ['company_id', 'title', 'stage', 'amount', 'closes_on'], 610, fn (int $i): array => [mt_rand(1, 340), ucfirst($faker->words(3, true)), ['lead', 'proposal', 'won', 'lost'][mt_rand(0, 3)], mt_rand(5, 900) * 100, $faker->dateTimeBetween('-6 months', '+6 months')->format('Y-m-d')]);

$analytics = $create('analytics', 'Page views, one row each', ['203.0.113.24' => 'web server'], limit: 24 * 1024 ** 2);
$tables($analytics, 'CREATE TABLE page_views (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, path VARCHAR(190) NOT NULL, referrer VARCHAR(190) NULL, country CHAR(2) NULL, seen_at DATETIME NOT NULL, KEY seen_at (seen_at), KEY path (path))');
$fill($analytics, 'page_views', ['path', 'referrer', 'country', 'seen_at'], 120_000, fn (int $i): array => ['/'.$nouns[$i % 12].'/'.($i % 320), mt_rand(0, 2) === 0 ? 'https://'.['duckduckgo.com', 'news.example', 'blog.example.com'][mt_rand(0, 2)] : null, array_rand($countries), $when(90)]);
foreach (Database::query()->get() as $database) {
    foreach (array_keys(array_filter(app(App\Browser\Schema::class, ['pdo' => app(Sessions::class)->connect($database, Sessions::FULL), 'database' => $database->name])->tables(), fn (array $table): bool => $table['kind'] === 'table')) as $table) {
        $server->rows("ANALYZE TABLE `{$database->name}`.`{$table}`");
    }
    app(Databases::class)->measure($database);
}
$say(Database::query()->count().' databases');

$marta->setMemberships([$shop->id => 'manager', $blog->id => 'editor']);
$paolo->setMemberships([$shop->id => 'anonymized', $analytics->id => 'viewer']);

// --- Database users -----------------------------------------------------------------------------
$users = app(DbUsers::class);
[, $password] = $users->create(['name' => 'shop_app', 'note' => 'The shop, in production', 'max_connections' => 60, 'max_statement_seconds' => 30, 'databases' => ['shop' => 'full', 'analytics' => 'write']], $demo);
$users->create(['name' => 'shop_reports', 'note' => 'Metabase', 'max_connections' => 10, 'databases' => ['shop' => 'read', 'crm' => 'read', 'analytics' => 'read']], $demo);
$users->create(['name' => 'blog', 'note' => 'WordPress', 'databases' => ['blog' => 'full']], $demo);
$users->create(['name' => 'crm_sync', 'databases' => ['crm' => 'write']], $demo);
$users->create(['name' => 'old_agency', 'note' => 'Contract ended in October', 'locked' => true, 'databases' => ['shop' => 'read']], $demo);

// --- Where copies go, and where databases come from ---------------------------------------------
$offsite = Connection::query()->create(['name' => 'Offsite', 'provider' => 'sftp', 'endpoint' => 'sftp://127.0.0.1:2022', 'username' => 'mario', 'secret' => 'mario-demo', 'path' => 'backups', 'crypt_password' => 'a long password of the demo']);
$say('offsite: '.(app(Connections::class)->check($offsite) ?? 'works'));

$server->run('CREATE DATABASE legacy_shop');
$server->run("CREATE USER 'legacy'@'127.0.0.1' IDENTIFIED BY 'legacy-demo'");
$server->run("GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON legacy_shop.* TO 'legacy'@'127.0.0.1'");
$server->run('CREATE TABLE legacy_shop.clients AS SELECT id, first_name, last_name, email FROM shop.customers WHERE id <= 500');
$old = Connection::query()->create(['name' => 'Old server', 'provider' => 'mariadb', 'endpoint' => 'mysql://127.0.0.1:'.config('mario.engine.port'), 'username' => 'legacy', 'secret' => 'legacy-demo', 'tls' => 'off']);
$say('old server: '.(app(Connections::class)->check($old) ?? 'works'));

// --- A week of copies, a mirror, transfers --------------------------------------------------------
$tasks = app(Tasks::class);
$plan = $shop->plan()->create(['rules' => [['every' => '6h', 'at' => '00:15', 'keep_days' => 3], ['every' => 'daily', 'at' => '03:00', 'keep_days' => 30], ['every' => 'weekly', 'at' => '04:00', 'day' => 7, 'keep_days' => 365]], 'enabled' => true, 'verify' => true, 'connection_id' => $offsite->id, 'remote_keep_days' => 90, 'keep_local' => true]);
$blog->plan()->create(['rules' => [['every' => 'daily', 'at' => '03:30', 'keep_days' => 14]], 'enabled' => true, 'keep_local' => true]);
$crm->plan()->create(['rules' => [['every' => 'daily', 'at' => '03:40', 'keep_days' => 14]], 'enabled' => true, 'keep_local' => true]);
$mirrorDatabase = app(Databases::class)->create(['name' => 'shop_dev', 'kind' => Database::KIND_MIRROR, 'access' => 'list', 'networks' => ['198.51.100.0/24' => 'office']], $demo);
Mirror::query()->create(['database_id' => $mirrorDatabase->id, 'source_id' => $shop->id, 'anonymize' => true, 'rules' => [['every' => 'daily', 'at' => '05:00', 'keep_days' => 14]], 'enabled' => true, 'last_due_at' => now()]);
$users->create(['name' => 'developers', 'note' => 'Shop data without personal data', 'databases' => ['shop_dev' => 'read']], $demo);

$today = Carbon::now();
for ($day = 5; $day >= 0; $day--) {
    foreach ([['03:00', $shop, 30], ['03:30', $blog, 14], ['03:40', $crm, 14]] as [$at, $database, $keep]) {
        $moment = $today->copy()->subDays($day)->setTimeFromTimeString($at);
        if ($moment->gt($today) || ($day > 2 && $database !== $shop)) {
            continue;
        }
        Carbon::setTestNow($moment);
        $task = $database === $shop ? $tasks->scheduledBackup($plan->fresh()->setRelation('database', $shop), $keep * 24) : $tasks->backup($database, null, ['kind' => 'scheduled', 'keep_days' => $keep]);
        if ($task->status !== Task::COMPLETED) {
            $say("{$database->name}: {$task->message}");
        }
    }
    if ($day < 3 && $today->copy()->subDays($day)->setTime(5, 0)->lt($today)) {
        Carbon::setTestNow($today->copy()->subDays($day)->setTime(5, 0));
        $say('mirror: '.$tasks->refresh($mirrorDatabase->fresh(), 14 * 24)->message);
    }
}
Carbon::setTestNow();
$tasks->backup($shop, $demo, ['note' => 'Before release 4.2']);
$archive = $create('legacy_archive', 'From the old server', access: 'none');
$say('import: '.$tasks->transfer('import', $archive, $old, ['remote_database' => 'legacy_shop'], $demo)->message);
Sync::query()->create(['database_id' => $archive->id, 'connection_id' => $old->id, 'direction' => 'import', 'remote_database' => 'legacy_shop', 'anonymize' => false, 'interval_minutes' => 1440, 'enabled' => true, 'next_run_at' => now()->addDay(), 'created_by' => $demo->id]);
$say(Backup::query()->count().' copies');

SavedQuery::query()->create(['database_id' => $shop->id, 'user_id' => $demo->id, 'name' => 'Sales by month', 'sql' => "SELECT DATE_FORMAT(placed_at, '%Y-%m') AS month, COUNT(*) AS orders, SUM(total) AS total\nFROM orders\nWHERE status <> 'cancelled'\nGROUP BY month\nORDER BY month DESC;"]);
SavedQuery::query()->create(['database_id' => $shop->id, 'user_id' => $demo->id, 'name' => 'Low stock', 'sql' => "SELECT sku, name, stock FROM products WHERE stock < 10 ORDER BY stock;"]);

// --- Usage: the sizes now are measured, the 30 days before them generated -------------------------
foreach (['shop' => [84_000, 5_200, 0.6], 'blog' => [21_000, 260, 0.2], 'crm' => [9_000, 900, 0.3], 'analytics' => [3_000, 42_000, 2.4], 'shop_dev' => [1_400, 0, 0.5]] as $name => [$reads, $writes, $growth]) {
    $size = (int) Database::query()->where('name', $name)->value('size');
    $tables = (int) Database::query()->where('name', $name)->value('tables_count');
    $rows = [];
    for ($h = 30 * 24; $h >= 1; $h--) {
        $at = now()->utc()->subHours($h)->startOfHour();
        $daily = 0.55 + 0.45 * sin(($at->hour - 9) / 24 * 2 * M_PI) - ($at->isWeekend() ? 0.25 : 0);
        $factor = max(0.05, $daily) * mt_rand(80, 120) / 100;
        $row = ['database' => $name, 'resolution' => DatabaseMetrics::HOURLY, 'at' => $at->toDateTimeString(), 'bytes' => (int) ($size * (1 - $growth / 100 * $h / 24)), 'tables' => $tables, 'connections' => max(1, (int) round(12 * $factor)), 'reads' => (int) ($reads / 24 * $factor), 'writes' => (int) ($writes / 24 * $factor)];
        $rows[] = $row;
        for ($m = 0; $h <= 72 && $m < 60; $m += 5) {
            $rows[] = ['resolution' => DatabaseMetrics::FINE, 'at' => $at->copy()->addMinutes($m)->toDateTimeString(), 'connections' => max(1, (int) round($row['connections'] * mt_rand(60, 100) / 100)), 'reads' => (int) ($row['reads'] / 12 * mt_rand(60, 140) / 100), 'writes' => (int) ($row['writes'] / 12 * mt_rand(60, 140) / 100)] + $row;
        }
    }
    foreach (array_chunk($rows, 300) as $chunk) {
        DB::table('database_metrics')->insertOrIgnore($chunk);
    }
}

// --- The monitor: a real application at work, recorded; the days before it generated ------------------
PanelSetting::write('monitor', ['slow_seconds' => 0.02]);
app(SlowLog::class)->ensure();
$traffic = fn (int $seconds) => proc_open([PHP_BINARY, __DIR__.'/traffic.php', (string) config('mario.engine.port'), 'shop_app', $password, (string) $seconds], [], $pipes);
$application = $traffic(16);
$say('recording: '.app(Recorder::class)->start($shop, 12, $demo)->refresh()->message);
proc_close($application);
app(SlowQueries::class)->add(app(SlowLog::class)->drain());

foreach (SlowQuery::query()->get() as $query) {
    for ($day = 1; $day < 14; $day++) {
        $factor = mt_rand(40, 160) / 100;
        $past = $query->replicate()->fill(['day' => now()->utc()->subDays($day)->toDateString(), 'first_at' => $query->first_at->subDays($day), 'last_at' => $query->last_at->subDays($day)]);
        $past->calls = max(1, (int) round($query->calls * $factor));
        foreach (['total_ms', 'rows_examined', 'rows_sent', 'rows_affected'] as $counter) {
            $past->{$counter} = $query->{$counter} * $past->calls / $query->calls;
        }
        $past->save();
    }
}

$rows = [];
for ($m = 30 * 24 * 60; $m >= 0; $m -= $m > 72 * 60 ? 60 : 5) {
    $at = now()->utc()->subMinutes($m);
    $fine = $m <= 72 * 60;
    $busy = max(0.08, 0.5 + 0.45 * sin(($at->hour - 9) / 24 * 2 * M_PI) - ($at->isWeekend() ? 0.2 : 0)) * mt_rand(85, 115) / 100;
    $row = ['cpu' => round(6 + 52 * $busy, 1), 'memory' => round(58 + 9 * $busy, 1), 'swap' => round(2 + 3 * $busy, 1), 'disk' => round(41 - $m / 14400, 1), 'connections' => (int) (4 + 38 * $busy), 'running' => (int) (3 * $busy), 'queries' => (int) (9200 * $busy), 'slow' => (int) (14 * $busy * mt_rand(0, 100) / 100), 'refused' => mt_rand(0, 9) === 0 ? mt_rand(1, 6) : 0];
    if ($fine) {
        $rows[] = ['resolution' => DatabaseMetrics::FINE, 'at' => DatabaseMetrics::slot($at)] + $row;
    }
    if (! $fine || $at->minute < 5) {
        $rows[] = ['resolution' => DatabaseMetrics::HOURLY, 'at' => $at->copy()->startOfHour(), 'queries' => $row['queries'] * 12, 'slow' => $row['slow'] * 12, 'refused' => $row['refused'] * 4] + $row;
    }
}
foreach (array_chunk($rows, 200) as $chunk) {
    DB::table('server_metrics')->insertOrIgnore($chunk);
}
foreach ([['45.155.205.18', 'root', '', 412, 0], ['45.155.205.18', 'admin', '', 380, 0], ['45.155.205.18', 'mysql', '', 96, 1], ['203.0.113.25', 'shop_app', 'shop', 14, 0], ['198.51.100.31', 'shop_reports', 'crm', 3, 2]] as [$address, $name, $database, $times, $ago]) {
    DB::table('refused_sign_ins')->insert(['day' => now()->utc()->subDays($ago)->toDateString(), 'address' => $address, 'user' => $name, 'database' => $database, 'times' => $times, 'first_at' => now()->subDays($ago)->subMinutes(50), 'last_at' => now()->subDays($ago)->subMinutes(4)]);
}
foreach (Database::query()->get() as $database) {
    app(Checkup::class)->run($database);
}
app(ServerCheckup::class)->run();
$say(Problem::query()->count().' problems found');
DB::table('notifications')->delete();

// --- What the tools of the server would say: this demo has none (demo/mario) ----------------------------
$tuned = ['innodb_buffer_pool_size' => 5838471168, 'innodb_log_file_size' => 2147483648, 'innodb_flush_log_at_trx_commit' => 2, 'innodb_io_capacity' => 2000, 'innodb_read_io_threads' => 4, 'max_connections' => 380, 'thread_cache_size' => 190, 'table_open_cache' => 4560, 'tmp_table_size' => 134217728, 'sort_buffer_size' => 2097152, 'join_buffer_size' => 1048576, 'aria_pagecache_buffer_size' => 176160768, 'tmpdir' => '/var/tmp', 'innodb_max_undo_log_size' => 1024 ** 3, 'innodb_buffer_pool_dump_pct' => 75, 'lock_wait_timeout' => 300];
$server = [
    'services.mario.tuning.state' => [
        'server' => ['ram' => 8 * 1024 ** 3, 'cpus' => 4, 'disk' => 'nvme', 'data' => (int) Database::query()->sum('size')], 'choices' => ['profile' => 'fast', 'memory' => 'auto', 'connections' => 'auto', 'swap' => 'auto', 'auto' => true],
        'settings' => $tuned, 'running' => $tuned, 'restart_needed' => [], 'swap' => ['total' => 8 * 1024 ** 3, 'used' => 214 * 1024 ** 2, 'files' => [4 * 1024 ** 3, 4 * 1024 ** 3], 'note' => null],
        'temporary' => ['path' => '/var/tmp', 'memory' => false, 'limit' => 64 * 1024 ** 3], 'ssh' => ['passwords' => false, 'root' => false], 'own' => [],
        'memory_pressure' => 0.2, 'applied_at' => now()->subDays(9)->toIso8601String(), 'checked_at' => now()->toIso8601String(),
    ],
    'services.mario.updates.state' => [
        'channel' => 'stable', 'auto' => true, 'current' => $version = trim((string) file_get_contents(base_path('../VERSION'))), 'latest' => $version, 'target' => $version, 'update_available' => false, 'checked_at' => now()->subHours(6)->toIso8601String(),
        'system' => ['status' => 'ok', 'message' => 'Updated 7 packages.', 'finished_at' => now()->subHours(7)->toIso8601String(), 'auto' => true, 'reboot_required' => false, 'changes' => ['caddy 2.6.2-14 → 2.6.2-15', 'libssl3t64 3.5.4-1 → 3.5.4-2'], 'mariadb' => ['version' => '11.8.6', 'available' => '11.8.8', 'previous' => '', 'updated_at' => '']],
    ],
    'mario.firewall.state' => ['enabled' => true] + app(MarioFirewall::class)->lists(),
    'services.mario.domains.state' => [
        'database' => ['domain' => config('mario.engine.public_host'), 'managed' => true, 'reason' => ''], 'panel' => ['domain' => 'panel.example.com', 'managed' => true, 'reason' => ''],
        'certificate' => ['names' => [config('mario.engine.public_host')], 'issuer' => "Let's Encrypt E7", 'ends_at' => now()->addDays(71)->toIso8601String(), 'public' => true],
    ],
];
foreach ($server as $key => $said) {
    is_dir(dirname((string) config($key))) || mkdir(dirname((string) config($key)), 0755, true);
    file_put_contents((string) config($key), json_encode($said, JSON_PRETTY_PRINT));
}

Notifier::send(new Alert('update.installed', 'Mario updated itself overnight', 'The newest release is installed; the previous one stays ready to go back to.', '/updates'));
Notifier::send(new Alert('attack.detected', 'shop: SQL injection in a query on products', 'A condition that is always true (OR 1 = 1) is part of the query.', '/databases/shop/monitor', [], 'shop'));
Notifier::send(new Alert('user.created', 'Marta Rossi was added', 'A user, on shop and blog.', '/settings/users'));
$say('ready: demo@mario.test / mario-demo');
