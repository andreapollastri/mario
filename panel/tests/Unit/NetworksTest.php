<?php

namespace Tests\Unit;

use App\MariaDb\Networks;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NetworksTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function written(): array
    {
        return [
            'an address' => ['203.0.113.7', '203.0.113.7'],
            'a network, its host bits cleared' => ['203.0.113.77/24', '203.0.113.0/24'],
            'a mask' => ['203.0.113.0/255.255.255.192', '203.0.113.0/26'],
            'a whole prefix' => ['203.0.113.7/32', '203.0.113.7'],
            'IPv6, shortened' => ['2001:DB8:0:0:0:0:0:5', '2001:db8::5'],
            'an IPv6 network' => ['2001:db8:1:2::9/64', '2001:db8:1:2::/64'],
            'IPv4 inside IPv6' => ['::ffff:203.0.113.7', '203.0.113.7'],
        ];
    }

    #[DataProvider('written')]
    public function test_addresses_are_kept_in_one_form(string $typed, string $kept): void
    {
        $this->assertSame($kept, Networks::clean($typed));
    }

    /** @return array<string, array{0: string}> */
    public static function refused(): array
    {
        return [
            'nothing' => [''], 'a name' => ['office.example.org'], 'everything' => ['0.0.0.0/0'], 'everything, IPv6' => ['::/0'],
            'a wrong prefix' => ['10.0.0.0/33'], 'a broken mask' => ['10.0.0.0/255.0.255.0'], 'this server' => ['127.0.0.1'], 'this server, IPv6' => ['::1'],
            'an IPv6 network MariaDB cannot match' => ['2001:db8:1:2::/60'], 'an IPv6 network that ends in zeros' => ['2001:db8::/48'],
            'a pattern' => ['203.0.113.%'],
        ];
    }

    #[DataProvider('refused')]
    public function test_what_cannot_be_filtered_is_refused(string $typed): void
    {
        $this->expectException(InvalidArgumentException::class);
        Networks::clean($typed);
    }

    public function test_the_hosts_of_a_user_never_overlap(): void
    {
        $hosts = Networks::hosts([
            1 => ['any' => false, 'networks' => ['203.0.113.0/24']],
            2 => ['any' => false, 'networks' => ['203.0.113.64/26', '198.51.100.9']],
            3 => ['any' => false, 'networks' => []],
        ]);

        ksort($hosts);
        $this->assertSame([
            '198.51.100.9' => [2],
            '203.0.113.0/255.255.255.192' => [1],
            '203.0.113.128/255.255.255.128' => [1],
            '203.0.113.64/255.255.255.192' => [1, 2],
        ], $hosts);
    }

    public function test_every_address_gets_the_databases_whose_lists_hold_it(): void
    {
        mt_srand(7);
        for ($round = 0; $round < 40; $round++) {
            $databases = [];
            for ($id = 1; $id <= 4; $id++) {
                $networks = [];
                for ($n = mt_rand(0, 4); $n > 0; $n--) {
                    $networks[] = Networks::clean('10.0.'.mt_rand(0, 3).'.'.mt_rand(0, 255).'/'.mt_rand(20, 32));
                }
                $databases[$id] = ['any' => $id === 4 && $round % 5 === 0, 'networks' => $networks];
            }
            $hosts = Networks::hosts($databases);

            for ($i = 0; $i < 60; $i++) {
                $ip = '10.0.'.mt_rand(0, 4).'.'.mt_rand(0, 255);
                $matching = array_filter(array_keys($hosts), fn (string $host): bool => $host !== '%' && Networks::holds((string) Networks::fromHost($host), $ip));
                $this->assertLessThanOrEqual(1, count($matching), "{$ip} matches more than one account");

                $expected = array_keys(array_filter($databases, fn (array $database): bool => $database['any'] || Networks::contains($database['networks'], $ip)));
                $host = Networks::match(array_map(strval(...), array_keys($hosts)), $ip);
                $this->assertSame($expected, $host === null ? [] : $hosts[$host], "round {$round}, {$ip}");
            }
        }
    }

    public function test_ipv6_networks_become_patterns_with_everything_around_them(): void
    {
        $hosts = Networks::hosts([
            1 => ['any' => false, 'networks' => ['2001:db8:1:2::/64']],
            2 => ['any' => false, 'networks' => ['2001:db8:1:2::7']],
        ]);

        $this->assertSame(['2001:db8:1:2:%' => [1], '2001:db8:1:2::7' => [1, 2]], $hosts);
        $this->assertSame('2001:db8:1:2::7', Networks::match(array_keys($hosts), '2001:db8:1:2::7'));
        $this->assertSame('2001:db8:1:2:%', Networks::match(array_keys($hosts), '2001:db8:1:2:aaaa::1'));
        $this->assertNull(Networks::match(array_keys($hosts), '2001:db8:1:3::1'));
    }

    public function test_a_text_field_holds_lists_and_notes(): void
    {
        $this->assertSame(
            ['203.0.113.7' => 'Office', '198.51.100.0/24' => null, '198.51.100.9' => null],
            Networks::fromText("203.0.113.7 # Office\n198.51.100.0/24, 198.51.100.9\n\n"),
        );
        $this->assertSame(['198.51.100.0/24', '203.0.113.7'], Networks::reduce(['198.51.100.9', '198.51.100.0/24', '203.0.113.7']));
    }
}
