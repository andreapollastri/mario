<?php

namespace App\Copies;

use App\Anonymize\Anonymizer;
use App\Audit\Audit;
use App\Browser\Browser;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\EngineException;
use App\Models\Backup;
use App\Support\Format;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Files of SQL that leave through the browser or the API: a copy as it is, or a database as it is now.
 */
class BackupDownload
{
    public function __construct(private BackupStore $store, private Destination $destination, private Dumper $dumper) {}

    public function backup(Backup $backup): BinaryFileResponse
    {
        set_time_limit(0);
        Audit::action('backups.downloaded', $backup, ['database' => $backup->database_name]);

        if ($backup->path !== null) {
            $path = $this->store->absolute($backup->path);
            is_file($path) || throw new EngineException('The file of this copy is not on the server any more.');

            return $this->file($path, $backup->fileName());
        }
        if ($backup->remote_path === null || $backup->remote === null) {
            throw new EngineException('The file of this copy is gone.');
        }

        $this->store->ensureRoom($backup->size);
        $path = $this->store->temporary();
        try {
            $this->destination->get($backup->remote, $backup->remote_path, $path);
        } catch (\Throwable $e) {
            @unlink($path);

            throw $e;
        }

        return $this->file($path, $backup->fileName())->deleteFileAfterSend();
    }

    /** The database as it is now. For large ones a backup, made in the background, is the way. */
    public function database(Browser $browser, bool $anonymize): BinaryFileResponse
    {
        set_time_limit(0);
        $database = $browser->database;
        $most = (int) config('mario.browser.export_bytes');
        if ((int) $database->size > $most) {
            throw new EngineException("{$database->name} holds ".Format::bytes((int) $database->size).': above '.Format::bytes($most).' make a backup, and download it when it is ready.');
        }

        $anonymize = $anonymize || $browser->masked();
        $this->store->ensureRoom((int) $database->size);
        $path = $this->store->temporary();
        try {
            $this->dumper->dump(Endpoint::server($database->name), $path, null, $anonymize ? Anonymizer::for($database) : null);
        } catch (\Throwable $e) {
            @unlink($path);

            throw $e;
        }
        Audit::action('databases.exported', $database, ['anonymized' => $anonymize]);

        return $this->file($path, $database->name.'-'.now()->format('Y-m-d-His').($anonymize ? '-anonymized' : '').'.sql.gz')->deleteFileAfterSend();
    }

    private function file(string $path, string $name): BinaryFileResponse
    {
        return response()->download($path, $name, ['Content-Type' => match (pathinfo($name, PATHINFO_EXTENSION)) {
            'gz' => 'application/gzip',
            'zip' => 'application/zip',
            default => 'application/sql',
        }]);
    }
}
