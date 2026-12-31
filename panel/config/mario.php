<?php

return [

    /*
    |--------------------------------------------------------------------------
    | The MariaDB server Mario looks after
    |--------------------------------------------------------------------------
    |
    | The panel signs in over the local socket as an account of its own, written here by the
    | installer. `public_host` and `public_port` are what people type in their applications.
    |
    */

    'engine' => [
        'socket' => env('MARIO_DB_SOCKET', '/run/mysqld/mysqld.sock'),
        // Only when the socket is empty (development, containers).
        'host' => env('MARIO_DB_HOST', '127.0.0.1'),
        'port' => (int) env('MARIO_DB_PORT', 3306),
        'username' => env('MARIO_DB_USERNAME', 'mario'),
        'password' => env('MARIO_DB_PASSWORD', ''),
        'public_host' => env('MARIO_DB_PUBLIC_HOST'),
        'public_port' => (int) env('MARIO_DB_PUBLIC_PORT', 3306),
        // The filesystem of the databases: the disk gauge of the dashboard. Ubuntu 26.04 keeps them in
        // /var/lib/mariadb, servers that came from an older release in /var/lib/mysql.
        'data_dir' => env('MARIO_DB_DATA_DIR', is_dir('/var/lib/mysql/mysql') ? '/var/lib/mysql' : '/var/lib/mariadb'),
        // The log of its errors and of the sign-ins it refuses; the panel only reads it.
        'error_log' => env('MARIO_DB_ERROR_LOG', '/var/log/mariadb/error.log'),
        // What applications check the certificate with, while it is not one of a public authority.
        'ca_file' => env('MARIO_DB_CA_FILE', '/etc/mysql/mario/ca.pem'),
        'client' => env('MARIO_DB_CLIENT', 'mariadb'),
        'dump' => env('MARIO_DB_DUMP', 'mariadb-dump'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Copies
    |--------------------------------------------------------------------------
    */

    'backups' => [
        'path' => env('MARIO_BACKUPS_PATH', '/var/lib/mario/backups'),
        'gzip_level' => (int) env('MARIO_BACKUPS_GZIP_LEVEL', 5),
        // A run that would leave less than this free on the disk is refused.
        'min_free_bytes' => (int) env('MARIO_BACKUPS_MIN_FREE', 512 * 1024 * 1024),
        // The largest dump that can be uploaded from the browser.
        'max_upload_bytes' => (int) env('MARIO_MAX_UPLOAD', 20 * 1024 * 1024 * 1024),
    ],

    // rclone carries the copies to S3 and SFTP.
    'rclone' => env('MARIO_RCLONE_BINARY', 'rclone'),

    // Mirrors: a run whose source lost more than this share of its tables or rows freezes the mirror.
    'mirrors' => [
        'freeze_percent' => (int) env('MARIO_MIRROR_FREEZE_PERCENT', 25),
        // Below this many rows a change of size says nothing.
        'freeze_min_rows' => (int) env('MARIO_MIRROR_FREEZE_MIN_ROWS', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tasks
    |--------------------------------------------------------------------------
    |
    | Everything that takes time is a row in `tasks` and a job in the queue (App\Jobs\RunTask), done by
    | `artisan queue:work`. Supervisor keeps the workers running (config/supervisor.conf): how many
    | work at the same time is MARIO_TASK_CONCURRENCY, set with `mario workers set`.
    |
    */

    'tasks' => [
        // Tasks running at the same time, one for each worker; the others wait their turn.
        'concurrency' => (int) env('MARIO_TASK_CONCURRENCY', 2),
        // How many days a task that is over stays in Activity.
        'keep_days' => (int) env('MARIO_TASKS_KEEP_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Data browser
    |--------------------------------------------------------------------------
    */

    'browser' => [
        'page_size' => 50,
        // A cell longer than this is cut in the list of rows; the row page shows it whole.
        'cell_length' => 120,
        // The SQL console.
        'query_seconds' => (int) env('MARIO_QUERY_SECONDS', 30),
        'query_rows' => (int) env('MARIO_QUERY_ROWS', 1000),
        // The API gives a whole database on the spot up to this size; above it, through a backup.
        'export_bytes' => (int) env('MARIO_EXPORT_BYTES', 1024 * 1024 * 1024),
        'import_bytes' => 64 * 1024 * 1024,
        // A CSV file up to this size is read while the page waits; a larger one by a worker.
        'import_now_bytes' => 2 * 1024 * 1024,
    ],

    /*
    |--------------------------------------------------------------------------
    | Networks
    |--------------------------------------------------------------------------
    */

    'networks' => [
        // How many addresses and networks one database can list.
        'max' => (int) env('MARIO_MAX_NETWORKS', 100),
        'allow_loopback' => (bool) env('MARIO_ALLOW_LOOPBACK_NETWORKS', false),
    ],

    // The server's own firewall, when `mario firewall on` handed the database port to Mario: the port
    // is then open only to the addresses in the lists.
    'firewall' => [
        'state' => env('MARIO_FIREWALL_STATE', '/var/lib/mario-firewall/state.json'),
        'sudo' => (bool) env('MARIO_FIREWALL_SUDO', true),
    ],

];
