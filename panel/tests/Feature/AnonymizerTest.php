<?php

namespace Tests\Feature;

use App\Anonymize\Anonymizer;
use App\Anonymize\Catalog;
use App\MariaDb\Sessions;
use App\Models\Database;
use App\Tasks\Tasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

class AnonymizerTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
    }

    private function for(Database $database): Anonymizer
    {
        return Anonymizer::for($database)->read(app(Sessions::class)->open($database));
    }

    public function test_names_decide_what_a_column_becomes(): void
    {
        $anonymizer = $this->for($this->shop());
        $expected = [
            'customers' => ['id' => 'keep', 'first_name' => 'firstName', 'last_name' => 'lastName', 'email' => 'safeEmail', 'phone' => 'phoneNumber', 'tax_code' => 'shape', 'country_code' => 'keep', 'birth_date' => 'birthDate', 'status' => 'keep', 'newsletter' => 'keep', 'api_token' => 'mask', 'preferences' => 'text', 'created_at' => 'keep'],
            'products' => ['name' => 'keep', 'price' => 'keep', 'picture' => 'mask'],
            'orders' => ['customer_id' => 'keep', 'customer_email' => 'safeEmail', 'number' => 'keep', 'note' => 'text', 'placed_at' => 'keep'],
            'countries' => ['name' => 'keep'],
        ];

        foreach ($expected as $table => $columns) {
            foreach ($columns as $column => $formatter) {
                $this->assertSame($formatter, $anonymizer->decision($table, $column)['formatter'], "{$table}.{$column}");
            }
        }
        $this->assertSame('follows', $anonymizer->decision('orders', 'customer_email')['source']);
    }

    public function test_the_same_value_always_becomes_the_same_and_relations_hold(): void
    {
        $shop = $this->shop();
        $first = $this->for($shop);
        $second = $this->for($shop);
        $email = $first->value('customers', 'email', 'ada.rossi@posta.it');

        $this->assertNotSame('ada.rossi@posta.it', $email);
        $this->assertMatchesRegularExpression('/@example\.(com|net|org)$/', (string) $email);
        $this->assertSame($email, $second->value('customers', 'email', 'ada.rossi@posta.it'));
        $this->assertSame($email, $first->value('orders', 'customer_email', 'ada.rossi@posta.it'));
        $this->assertNotSame($email, $first->value('customers', 'email', 'luc@exemple.fr'));
        $this->assertNull($first->value('customers', 'phone', null));
        $this->assertNull($first->value('customers', 'api_token', 'tok_live_ada'));
        $this->assertMatchesRegularExpression('/^[A-Z]{6}\d\d[A-Z]\d\d[A-Z]\d{3}[A-Z]$/', (string) $first->value('customers', 'tax_code', 'RSSDAA80A41H501U'));

        // Another key, another server: other names.
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        app()->forgetInstance(Sessions::class);
        app(Sessions::class)->ensure($shop);
        $this->assertNotSame($email, $this->for($shop)->value('customers', 'email', 'ada.rossi@posta.it'));
    }

    public function test_nothing_real_is_left_inside_a_json_document(): void
    {
        $json = (string) $this->for($this->shop())->value('customers', 'preferences', '{"theme":"dark","contact":"ada.rossi@posta.it","size":42,"api_token":"x","list":["Ada"]}');
        $decoded = json_decode($json, true);

        $this->assertSame(['theme', 'contact', 'size', 'api_token', 'list'], array_keys($decoded));
        $this->assertStringNotContainsString('ada', strtolower($json));
        $this->assertSame(42, $decoded['size']);
        $this->assertNull($decoded['api_token']);
        $this->assertStringEndsWith('@example.com', $decoded['contact']);
    }

    public function test_rules_of_the_database_win_with_the_formatters_of_its_country(): void
    {
        $shop = $this->shop();
        $shop->update(['mask_locale' => 'it_IT']);
        $shop->maskRules()->createMany([
            ['table_name' => 'customers', 'column_name' => 'tax_code', 'formatter' => 'taxId'],
            ['table_name' => 'customers', 'column_name' => 'first_name', 'formatter' => 'keep'],
            ['table_name' => 'customers', 'column_name' => 'last_name', 'formatter' => 'mask'],
            ['table_name' => 'customers', 'column_name' => 'phone', 'formatter' => 'exec'],
            ['table_name' => 'customers', 'column_name' => 'status', 'formatter' => 'word'],
        ]);
        $anonymizer = $this->for($shop);

        $this->assertArrayHasKey('taxId', Catalog::local('it_IT'));
        $this->assertSame('chosen', $anonymizer->decision('customers', 'tax_code')['source']);
        $this->assertMatchesRegularExpression('/^[A-Z]{6}/', (string) $anonymizer->value('customers', 'tax_code', 'RSSDAA80A41H501U'));
        $this->assertSame('Ada', $anonymizer->value('customers', 'first_name', 'Ada'));
        $this->assertSame('', $anonymizer->value('customers', 'last_name', 'Rossi'));
        // Not a formatter of the lists, and not something an enumeration can take: the default.
        $this->assertSame('phoneNumber', $anonymizer->decision('customers', 'phone')['formatter']);
        $this->assertSame('active', $anonymizer->value('customers', 'status', 'active'));
        $this->assertFalse(Catalog::known('exec', 'it_IT'));
    }

    public function test_unique_columns_stay_unique_and_every_type_loads(): void
    {
        $shop = $this->database();
        $pdo = app(Sessions::class)->connect($shop, Sessions::FULL);
        $pdo->exec("CREATE TABLE people (id INT AUTO_INCREMENT PRIMARY KEY, city VARCHAR(12) UNIQUE, phone BIGINT UNIQUE, ip_address INET6, last_ip INET4 NOT NULL, secret_pin VARCHAR(20) NOT NULL UNIQUE, born DATE NOT NULL, dob DATETIME, photo BLOB NOT NULL, place POINT, ref UUID, y YEAR, doc JSON, bio TEXT, price DECIMAL(8,2), flags SET('a','b') NOT NULL)");
        $insert = $pdo->prepare("INSERT INTO people (city, phone, ip_address, last_ip, secret_pin, born, dob, photo, place, ref, y, doc, bio, price, flags) VALUES (?, ?, '2001:db8::1', '192.0.2.1', ?, '1990-01-01', '1990-01-01 10:00', 0x00ff, POINT(1, 2), UUID(), 1999, '[\"Ada\", {\"n\": 1}]', 'Lives near the harbour', 9.90, 'a,b')");
        for ($i = 0; $i < 400; $i++) {
            $insert->execute(["City {$i}", 390000000 + $i, "pin-{$i}"]);
        }

        $task = app(Tasks::class)->copy($shop, ['to' => 'mt_copy', 'anonymize' => true]);

        $this->assertSame('completed', $task->status, (string) $task->message);
        $this->assertSame('400', $this->server->value('SELECT COUNT(DISTINCT city) FROM mt_copy.people'));
        $this->assertSame('0', $this->server->value('SELECT COUNT(*) FROM mt_copy.people c JOIN mt_shop.people s USING (id) WHERE c.city = s.city OR c.phone = s.phone OR c.secret_pin = s.secret_pin OR c.ip_address = s.ip_address OR c.last_ip = s.last_ip OR c.bio = s.bio OR c.born = s.born'));
        $this->assertSame('400', $this->server->value("SELECT COUNT(*) FROM mt_copy.people WHERE flags = 'a,b' AND price = 9.90 AND y = 1999"));
    }
}
