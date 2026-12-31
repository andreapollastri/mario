<?php

namespace App\MariaDb\Copy;

use App\Anonymize\Anonymizer;
use App\Copies\BackupStore;
use App\MariaDb\EngineException;
use App\MariaDb\Sql;
use PDO;
use Throwable;

/**
 * Copies a database to a file: tables, rows, views, routines, triggers, events and sequences, as they
 * all were at one moment, without stopping whoever is using it.
 */
class Dumper
{
    /** Rows of an anonymized copy go in statements of about this size. */
    private const int STATEMENT = 524288;

    /**
     * @param  (callable(int $bytes): void)|null  $progress  called often; may throw to stop
     */
    public function dump(Endpoint $source, string $path, ?callable $progress = null, ?Anonymizer $anonymizer = null): DumpFile
    {
        $partial = $path.BackupStore::PARTIAL;

        try {
            $writer = new DumpWriter($partial);
            $tick = $progress === null ? null : fn () => $progress($writer->bytes());

            if ($anonymizer === null) {
                $this->run($source, ['--routines', '--triggers', '--events'], $writer, $tick);
                if (! $writer->complete()) {
                    throw new EngineException('The copy was cut short: mariadb-dump did not get to the end.');
                }
            } else {
                $this->anonymized($source, $writer, $anonymizer, $tick);
            }

            $file = $writer->finish();

            if (! @rename($partial, $path)) {
                throw new EngineException('The copy could not be moved to '.$path.'.');
            }

            return $file;
        } catch (Throwable $e) {
            @unlink($partial);

            throw $e;
        }
    }

    /**
     * @param  list<string>  $options
     * @param  (callable(): void)|null  $tick
     */
    private function run(Endpoint $source, array $options, DumpWriter $writer, ?callable $tick): void
    {
        $source->withOptionsFile(function (string $file) use ($source, $options, $writer, $tick): void {
            $client = new Client([
                (string) config('mario.engine.dump', 'mariadb-dump'), '--defaults-file='.$file,
                '--single-transaction', '--quick', '--hex-blob', '--no-tablespaces', '--max-allowed-packet=1G', '--net-buffer-length=1M',
                ...$options, '--', $source->database,
            ], $tick);

            try {
                $client->read(fn (string $chunk) => $writer->write($chunk));
            } catch (Throwable $e) {
                $client->stop();

                throw $e;
            }

            $result = $client->finish();
            if ($result['code'] !== 0) {
                throw new EngineException($source->describe($result['error'] ?: "mariadb-dump stopped with exit code {$result['code']}."));
            }
        });
    }

    /**
     * The structure from mariadb-dump, the rows read here and changed on the way: no real value is ever
     * written to the file, not even for a moment.
     *
     * @param  (callable(): void)|null  $tick
     */
    private function anonymized(Endpoint $source, DumpWriter $writer, Anonymizer $anonymizer, ?callable $tick): void
    {
        $this->run($source, ['--no-data', '--skip-triggers'], $writer, $tick);

        $schema = $source->pdo();
        $reader = $source->pdo(buffered: false);
        $reader->exec("SET SESSION time_zone = '+00:00'");
        $reader->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $reader->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        $writer->write("\n/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;\n/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;\n/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;\n/*!40103 SET TIME_ZONE='+00:00' */;\n/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;\n");

        $anonymizer->read($schema);

        foreach ($anonymizer->tables() as $table) {
            $this->table($reader, $writer, $anonymizer, $table, $tick);
        }

        $writer->write("\n/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;\n/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;\n/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;\n");
        $reader->exec('COMMIT');

        // After the rows: a trigger must not run while they are loaded.
        $this->run($source, ['--no-data', '--no-create-info', '--routines', '--triggers', '--events'], $writer, $tick);
    }

    /** @param  (callable(): void)|null  $tick */
    private function table(PDO $reader, DumpWriter $writer, Anonymizer $anonymizer, string $table, ?callable $tick): void
    {
        $columns = $anonymizer->storedColumns($table);
        if ($columns === []) {
            return;
        }

        $names = implode(', ', array_map(fn (array $column): string => Sql::id($column['name']), $columns));
        $writer->write("\n--\n-- Dumping data for table ".Sql::id($table)."\n--\n\n");
        $insert = 'INSERT INTO '.Sql::id($table)." ({$names}) VALUES\n";
        $statement = $reader->query("SELECT {$names} FROM ".Sql::id($table), PDO::FETCH_NUM);
        $buffer = '';
        $rows = 0;

        foreach ($statement as $row) {
            $buffer .= ($buffer === '' ? $insert : ",\n").'('.implode(',', $anonymizer->literals($table, $row)).')';
            if (strlen($buffer) >= self::STATEMENT) {
                $writer->write($buffer.";\n");
                $buffer = '';
            }
            if ($tick !== null && ++$rows % 500 === 0) {
                $tick();
            }
        }

        if ($buffer !== '') {
            $writer->write($buffer.";\n");
        }
        $statement->closeCursor();
    }
}
