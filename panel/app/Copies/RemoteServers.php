<?php

namespace App\Copies;

use App\MariaDb\Copy\Endpoint;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\Models\Connection;
use PDO;
use PDOException;
use Throwable;

/**
 * Other MariaDB and MySQL servers: whether they answer, and what is on them.
 */
class RemoteServers
{
    /** Try the connection. Returns the error, or null, and remembers it. */
    public function check(Connection $connection): ?string
    {
        $error = null;

        try {
            $this->databases($connection);
        } catch (Throwable $e) {
            $error = mb_strimwidth($e->getMessage(), 0, 480, '…');
        }

        $connection->forceFill(['checked_at' => now(), 'check_error' => $error])->saveQuietly();

        return $error;
    }

    /**
     * The databases the user of the connection can see.
     *
     * @return list<array{name: string, size: int, tables: int}>
     */
    public function databases(Connection $connection): array
    {
        try {
            $rows = Endpoint::remote($connection, 'information_schema')->pdo()->query(
                "SELECT s.SCHEMA_NAME AS name, COALESCE(SUM(t.DATA_LENGTH + t.INDEX_LENGTH), 0) AS size, SUM(t.TABLE_TYPE = 'BASE TABLE') AS num FROM information_schema.SCHEMATA s LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = s.SCHEMA_NAME WHERE s.SCHEMA_NAME NOT IN ('".implode("','", Server::SYSTEM_DATABASES)."') GROUP BY s.SCHEMA_NAME ORDER BY s.SCHEMA_NAME",
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new EngineException(Server::explain($e), 0, $e);
        }

        return array_map(fn (array $row): array => ['name' => (string) $row['name'], 'size' => (int) $row['size'], 'tables' => (int) $row['num']], $rows);
    }
}
