<?php

/**
 * The installation, step by step, as scripts/autoinstall.sh prints it: the terminals of the home page and of the
 * Quickstart. When the installer changes what it asks or prints, change it here too. Long stretches of package
 * output are shortened to one progress bar; lines starting with # are notes for the reader, not output.
 */

$head = static fn (string $t, int $d = 260): array => ['o' => [[$t, 'hl']], 'd' => $d];
$line = static fn (string $t, int $d = 60): array => ['o' => $t, 'd' => $d];
$note = static fn (string $t, int $d = 400): array => ['o' => [[$t, 'dim']], 'd' => $d];
$ok = static fn (string $t, int $d = 500): array => ['o' => [['✓ ', 'ok'], [$t, '']], 'd' => $d];
$server = 'ubuntu@db:~$';
$app = 'you@laptop:~$';

return [
    [
        'title' => 'Step 1 — Point the DNS',
        'label' => 'Point the DNS',
        'text' => 'One name for the database and one for the panel — or one for both — at the server, before you start: Let’s Encrypt checks them.',
        'script' => [
            ['c' => 'curl -4 -s ifconfig.me', 'nocopy' => true],
            ['o' => '203.0.113.10', 'd' => 500],
            $note('# the address of this server; now the two names you chose:'),
            ['c' => 'dig +short db.example.com panel.example.com', 'nocopy' => true],
            ['o' => '203.0.113.10', 'd' => 500],
            ['o' => '203.0.113.10'],
            $ok('Both names point here: Let’s Encrypt can issue their certificates.'),
        ],
    ],
    [
        'title' => 'Step 2 — Run the installer',
        'label' => 'Run the installer',
        'text' => 'One command on a fresh Ubuntu 26.04. It asks for the two names and the first account, and nothing else.',
        'script' => [
            ['c' => 'curl -fsSL https://raw.githubusercontent.com/andreapollastri/mario/main/scripts/autoinstall.sh | sudo bash', 'p' => $server],
            $head('Mario — MariaDB with a panel', 600),
            ['o' => ''],
            ['ask' => 'Domain of the database, such as db.example.com:', 'a' => 'db.example.com'],
            ['ask' => 'Domain of the panel [db.example.com]:', 'a' => 'panel.example.com'],
            ['ask' => 'Email of the first admin:', 'a' => 'you@example.com'],
            ['ask' => 'Password, 12 characters or more [make one]:', 'a' => ''],
            ['ask' => 'Go on? [Y/n]', 'a' => 'y'],
        ],
    ],
    [
        'title' => 'Step 3 — It sets the server up',
        'label' => 'Wait a minute',
        'text' => 'MariaDB from Ubuntu’s archive, fitted to the memory, the processors and the disk it finds; the panel; the certificates; the firewall.',
        'script' => [
            $head('Packages', 200),
            ['bar' => 'mariadb-server caddy php-fpm rclone nftables … ', 'ms' => 1800],
            ['o' => ''],
            $head('The panel', 300),
            ['bar' => 'composer install, migrations, caches ', 'ms' => 1000],
            ['o' => ''],
            $head('MariaDB', 300),
            $line('restarting MariaDB: some settings are read only when it starts', 300),
            ['o' => ''],
            $head('Certificates', 300),
            $line('MariaDB has the certificate of db.example.com', 700),
            $line('Port 3306: only this server gets in, until a database lists an address.', 200),
            ['o' => ''],
            $head('Mario is ready', 500),
            $line('Panel      https://panel.example.com'),
            $line('Sign in    you@example.com'),
            $line('Password   9yAtWm62H5Ozuk3s22JN   (shown only now)'),
            $line('Database   db.example.com, port 3306'),
        ],
    ],
    [
        'title' => 'Step 4 — A database for your application',
        'label' => 'Create a database',
        'text' => 'From the panel, or in one call to the API: the database, its user, the addresses it accepts, its nightly copies.',
        'script' => [
            ['c' => 'sudo mario token you@example.com --name=deploy', 'p' => $server, 'nocopy' => true],
            ['o' => [['1|kQ3v…', 'dim']], 'd' => 500],
            $note('# from anywhere:'),
            ['c' => 'curl https://panel.example.com/api/databases/provision -H "Authorization: Bearer $TOKEN" --json \'{"name": "shop", "networks": ["203.0.113.24"]}\' | jq .data.env', 'p' => $app, 'nocopy' => true],
            ['o' => '{', 'd' => 700],
            ['o' => '  "DB_CONNECTION": "mariadb",'],
            ['o' => '  "DB_HOST": "db.example.com",'],
            ['o' => '  "DB_PORT": 3306,'],
            ['o' => '  "DB_DATABASE": "shop",'],
            ['o' => '  "DB_USERNAME": "shop",'],
            ['o' => '  "DB_PASSWORD": "w7Kq…",'],
            ['o' => '  "MYSQL_ATTR_SSL_CA": "/etc/ssl/certs/ca-certificates.crt"'],
            ['o' => '}'],
            $ok('Paste it into the .env of the application.'),
        ],
    ],
    [
        'title' => 'Step 5 — Connect',
        'label' => 'Connect',
        'text' => 'Encrypted, with a certificate clients can check — and only from the addresses in the list.',
        'script' => [
            ['c' => 'php artisan migrate', 'p' => 'forge@web:~/shop$', 'nocopy' => true],
            ['o' => [['   INFO  ', 'ok'], ['Running migrations.', '']], 'd' => 700],
            ['o' => '  0001_01_01_000000_create_users_table ............ 18.21ms DONE'],
            $note('# from an address that is not in the list, not even a sign-in:'),
            ['c' => 'mariadb -h db.example.com -u shop -p shop', 'p' => $app, 'nocopy' => true],
            ['o' => [["ERROR 2002 (HY000): Can't connect to server on 'db.example.com' (110)", 'err']], 'd' => 900],
            $ok('Add an address in the Access tab: it works at once.'),
        ],
    ],
];
