<?php

namespace App\MariaDb;

use InvalidArgumentException;

/**
 * Addresses and networks, and the accounts they become on the server.
 *
 * MariaDB decides who may come in by the host of an account: 'app'@'203.0.113.7',
 * 'app'@'203.0.113.0/255.255.255.0'. When two accounts of the same user match an address it does not
 * promise to pick the narrower one, so the networks of all the databases of a user are first cut into
 * blocks that never overlap: each block is one account, and gets the databases whose lists hold it.
 */
final class Networks
{
    /**
     * An address or a network as Mario keeps it: "203.0.113.7", "203.0.113.0/24", "2001:db8:1:2::/64".
     * The bits after the prefix are cleared. Throws, in words, for anything else.
     */
    public static function clean(string $value): string
    {
        $value = strtolower(trim($value));

        if ($value === '') {
            throw new InvalidArgumentException('Type an address or a network.');
        }

        [$address, $prefix] = array_pad(explode('/', $value, 2), 2, null);
        $address = trim($address, '[]');
        $packed = @inet_pton($address);

        if ($packed === false) {
            throw new InvalidArgumentException("“{$value}” is not an address or a network: use 203.0.113.7, 203.0.113.0/24 or 2001:db8:1:2::/64.");
        }

        // ::ffff:203.0.113.7 is an IPv4 address in disguise.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
            $prefix = $prefix === null ? null : (ctype_digit($prefix) ? (string) ((int) $prefix - 96) : $prefix);
        }

        $bits = strlen($packed) * 8;

        if ($prefix !== null && $bits === 32 && preg_match('/^\d+\.\d+\.\d+\.\d+$/', $prefix)) {
            $prefix = self::prefixOfMask($prefix);
        }

        if ($prefix !== null && (! ctype_digit((string) $prefix) || (int) $prefix > $bits)) {
            throw new InvalidArgumentException("“{$value}” has a wrong prefix: it goes from /1 to /{$bits}.");
        }

        $prefix = $prefix === null ? $bits : (int) $prefix;

        if ($prefix === 0) {
            throw new InvalidArgumentException('That is every address there is: choose “Anywhere” instead.');
        }

        $packed = self::network($packed, $prefix);
        $text = (string) inet_ntop($packed);

        if (! config('mario.networks.allow_loopback') && (($bits === 32 && ord($packed[0]) === 127) || $text === '::1')) {
            throw new InvalidArgumentException('This server itself can always connect: there is no need to list it.');
        }

        if ($bits === 128 && $prefix < 128 && self::hostV6($packed, $prefix) === null) {
            throw new InvalidArgumentException("MariaDB cannot filter on {$text}/{$prefix}: for IPv6 use single addresses, or networks that end on a 16-bit boundary (/32, /48, /64, /80) and not on zeros.");
        }

        return $prefix === $bits ? $text : "{$text}/{$prefix}";
    }

    /** @param  iterable<string>  $networks */
    public static function contains(iterable $networks, string $ip): bool
    {
        foreach ($networks as $network) {
            if (self::holds($network, $ip)) {
                return true;
            }
        }

        return false;
    }

    /** Whether a clean network holds an address (or the whole of a narrower network). */
    public static function holds(string $network, string $inner): bool
    {
        [$a, $prefix] = self::parse($network);
        [$b, $innerPrefix] = self::parse($inner);

        if (strlen($b) === 16 && str_starts_with($b, str_repeat("\0", 10)."\xff\xff")) {
            [$b, $innerPrefix] = [substr($b, 12), $innerPrefix - 96];
        }

        return $a !== '' && strlen($a) === strlen($b) && $prefix <= $innerPrefix && self::network($b, $prefix) === self::network($a, $prefix);
    }

    /**
     * The hosts a user needs an account for, each with the databases reached from there.
     *
     * @param  array<int, array{any: bool, networks: list<string>}>  $databases  by id
     * @return array<string, list<int>> host as MariaDB writes it => database ids
     */
    public static function hosts(array $databases): array
    {
        $everywhere = array_keys(array_filter($databases, fn (array $database): bool => $database['any']));
        $hosts = $everywhere === [] ? [] : ['%' => $everywhere];
        $listed = array_filter($databases, fn (array $database): bool => ! $database['any'] && $database['networks'] !== []);

        // IPv4: every edge of every network cuts the line of addresses; between two edges the databases
        // are the same. Neighbours with the same databases are joined, then written as CIDR blocks.
        $ranges = [];
        $edges = [];
        $v6 = [];

        foreach ($listed as $id => $database) {
            foreach ($database['networks'] as $network) {
                [$packed, $prefix] = self::parse($network);
                if (strlen($packed) === 4) {
                    $start = self::long($packed);
                    $end = $start + (1 << (32 - $prefix));
                    $ranges[] = [$start, $end, $id];
                    $edges[$start] = $edges[$end] = true;
                } elseif (strlen($packed) === 16) {
                    $v6[$network] = true;
                }
            }
        }

        $edges = array_keys($edges);
        sort($edges);
        $spans = [];

        for ($i = 0; $i < count($edges) - 1; $i++) {
            $ids = [];
            foreach ($ranges as [$start, $end, $id]) {
                if ($start <= $edges[$i] && $end >= $edges[$i + 1]) {
                    $ids[$id] = true;
                }
            }
            if ($ids === []) {
                continue;
            }
            $ids = self::merge(array_keys($ids), $everywhere);
            $last = array_key_last($spans);
            if ($last !== null && $spans[$last][1] === $edges[$i] && $spans[$last][2] === $ids) {
                $spans[$last][1] = $edges[$i + 1];
            } else {
                $spans[] = [$edges[$i], $edges[$i + 1], $ids];
            }
        }

        foreach ($spans as [$start, $end, $ids]) {
            foreach (self::blocks($start, $end) as [$address, $prefix]) {
                $hosts[self::hostV4($address, $prefix)] = $ids;
            }
        }

        // IPv6: a pattern (2001:db8:1:2:%). Here MariaDB does look at the longer one first, so an
        // account gets the databases of every network around it.
        foreach (array_keys($v6) as $network) {
            [$packed, $prefix] = self::parse($network);
            $host = $prefix === 128 ? (string) inet_ntop($packed) : self::hostV6($packed, $prefix);
            if ($host === null) {
                continue;
            }
            $ids = [];
            foreach ($listed as $id => $database) {
                foreach ($database['networks'] as $other) {
                    if (self::holds($other, $network)) {
                        $ids[] = $id;
                        break;
                    }
                }
            }
            $hosts[$host] = self::merge($ids, $everywhere);
        }

        return $hosts;
    }

    /**
     * The host of an account, back to a network: "203.0.113.0/24", "any" for %, null for a name.
     */
    public static function fromHost(string $host): ?string
    {
        if ($host === '%') {
            return 'any';
        }

        if (preg_match('#^(\d+\.\d+\.\d+\.\d+)/(\d+\.\d+\.\d+\.\d+)$#', $host, $m)) {
            return $m[1].'/'.self::prefixOfMask($m[2]);
        }

        if (str_ends_with($host, ':%')) {
            $groups = explode(':', substr($host, 0, -2));

            return implode(':', $groups).'::/'.(count($groups) * 16);
        }

        return @inet_pton($host) === false ? null : $host;
    }

    /**
     * Which of these hosts MariaDB matches a client on.
     *
     * @param  list<string>  $hosts
     */
    public static function match(array $hosts, string $ip): ?string
    {
        $best = null;
        $bestPrefix = -1;

        foreach ($hosts as $host) {
            $network = self::fromHost($host);
            if ($network === null) {
                continue;
            }
            if ($network === 'any') {
                $best ??= $host;

                continue;
            }
            if (self::holds($network, $ip) && self::parse($network)[1] > $bestPrefix) {
                [$best, $bestPrefix] = [$host, self::parse($network)[1]];
            }
        }

        return $best;
    }

    /**
     * The networks of a list without the ones inside another one: for the firewall.
     *
     * @param  list<string>  $networks
     * @return list<string>
     */
    public static function reduce(array $networks): array
    {
        $networks = array_values(array_unique($networks));

        return array_values(array_filter($networks, function (string $network) use ($networks): bool {
            foreach ($networks as $other) {
                if ($other !== $network && self::holds($other, $network)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * The networks of a text field: one on a line, or with commas; what follows # is a note.
     *
     * @return array<string, string|null> network => note
     */
    public static function fromText(string $text): array
    {
        $networks = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            [$list, $note] = array_pad(explode('#', $line, 2), 2, null);
            foreach (preg_split('/[\s,;]+/', trim($list), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $network) {
                $networks[self::clean($network)] = $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 120);
            }
        }

        return $networks;
    }

    /** @return array{0: string, 1: int} packed address and prefix; an empty string when it is not one */
    private static function parse(string $network): array
    {
        [$address, $prefix] = array_pad(explode('/', $network, 2), 2, null);
        $packed = @inet_pton($address);

        return $packed === false ? ['', 0] : [$packed, $prefix === null ? strlen($packed) * 8 : (int) $prefix];
    }

    /** The first address of a network. */
    private static function network(string $packed, int $prefix): string
    {
        $out = '';
        for ($i = 0; $i < strlen($packed); $i++) {
            $bits = max(0, min(8, $prefix - $i * 8));
            $out .= chr(ord($packed[$i]) & (0xFF << (8 - $bits)) & 0xFF);
        }

        return $out;
    }

    private static function long(string $packed): int
    {
        return (int) unpack('N', $packed)[1];
    }

    private static function hostV4(int $address, int $prefix): string
    {
        $text = long2ip($address);

        return $prefix === 32 ? $text : $text.'/'.long2ip((0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF);
    }

    /**
     * The pattern that matches the addresses of an IPv6 network as MariaDB prints them, or null when no
     * pattern can: the zeros of an address are written as "::", so a network has to end on a 16-bit
     * group that is not zero and have no two zero groups in a row.
     */
    private static function hostV6(string $packed, int $prefix): ?string
    {
        if ($prefix % 16 !== 0 || $prefix < 16) {
            return null;
        }

        $groups = array_map(dechex(...), array_slice(array_values(unpack('n8', $packed)), 0, intdiv($prefix, 16)));

        if (end($groups) === '0' || str_contains(':'.implode(':', $groups).':', ':0:0:')) {
            return null;
        }

        return implode(':', $groups).':%';
    }

    /** @return list<array{0: int, 1: int}> the CIDR blocks of [start, end) */
    private static function blocks(int $start, int $end): array
    {
        $blocks = [];
        while ($start < $end) {
            $size = $start === 0 ? 1 << 32 : $start & -$start;
            while ($size > $end - $start) {
                $size >>= 1;
            }
            $blocks[] = [$start, 32 - (int) log($size, 2)];
            $start += $size;
        }

        return $blocks;
    }

    private static function prefixOfMask(string $mask): string
    {
        $long = ip2long($mask);
        $inverse = $long === false ? null : (~$long & 0xFFFFFFFF);

        return $inverse === null || ($inverse & ($inverse + 1)) !== 0 ? 'x' : (string) (32 - strlen(ltrim(decbin($inverse), '0')));
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     * @return list<int>
     */
    private static function merge(array $a, array $b): array
    {
        $ids = array_values(array_unique([...$a, ...$b]));
        sort($ids);

        return $ids;
    }
}
