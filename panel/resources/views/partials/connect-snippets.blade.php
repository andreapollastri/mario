{{-- Ready-to-paste configuration. Needs $host, $port, $dbName, $user, $password and $tls. --}}
@php
    $id = 'snippet-'.substr(md5($dbName.$user), 0, 8);
    // While the certificate is one this server signed, applications need the file that goes with it.
    $private = $tls && is_file((string) config('mario.engine.ca_file'));
    $ca = \App\Access\DbUsers::authority();
    $cliTls = $private ? " --ssl-ca={$ca}" : ' --ssl-verify-server-cert';
    $snippets = [
        'laravel' => ['Laravel', "# .env\nDB_CONNECTION=mariadb\nDB_HOST={$host}\nDB_PORT={$port}\nDB_DATABASE={$dbName}\nDB_USERNAME={$user}\nDB_PASSWORD={$password}".($tls ? "\nMYSQL_ATTR_SSL_CA={$ca}" : '')],
        'cli' => ['Command line', "mariadb --host={$host} --port={$port} --user={$user} --password".($tls ? $cliTls : '')." {$dbName}\n\n# a copy of the whole database\nmariadb-dump --host={$host} --port={$port} --user={$user} --password".($tls ? $cliTls : '')." \\\n  --single-transaction --routines --triggers {$dbName} | gzip > {$dbName}.sql.gz"],
        'php' => ['PHP', "\$pdo = new PDO(\n    'mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4',\n    '{$user}',\n    '{$password}',\n    [\n        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,".($tls ? "\n        Pdo\\Mysql::ATTR_SSL_CA => '{$ca}'," : '')."\n    ],\n);"],
        'node' => ['Node.js', "import mysql from 'mysql2/promise';\n".($private ? "import { readFileSync } from 'node:fs';\n" : '')."\nconst db = await mysql.createConnection({\n  host: '{$host}',\n  port: {$port},\n  database: '{$dbName}',\n  user: '{$user}',\n  password: '{$password}',".($tls ? "\n  ssl: { ".($private ? "ca: readFileSync('{$ca}')" : 'rejectUnauthorized: true')." }," : '')."\n});"],
        'python' => ['Python', "import pymysql\n\ndb = pymysql.connect(\n    host=\"{$host}\",\n    port={$port},\n    database=\"{$dbName}\",\n    user=\"{$user}\",\n    password=\"{$password}\",".($tls ? "\n    ssl={\"ca\": \"{$ca}\"}," : '')."\n)"],
        'url' => ['URL', "mysql://{$user}:{$password}@{$host}:{$port}/{$dbName}"],
    ];
@endphp
<div class="snippet">
    <div class="snippet-tabs" role="tablist" aria-label="Clients">
        @foreach ($snippets as $key => [$label])
            <button type="button" class="snippet-tab" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}" aria-controls="{{ $id }}-{{ $key }}">{{ $label }}</button>
        @endforeach
    </div>
    @foreach ($snippets as $key => [, $text])
        <div class="snippet-pane" id="{{ $id }}-{{ $key }}" role="tabpanel" @unless ($loop->first) hidden @endunless>
            <button type="button" class="btn btn-xs" data-copy-from="#{{ $id }}-{{ $key }} pre">Copy</button>
<pre>{{ $text }}</pre>
        </div>
    @endforeach
</div>
