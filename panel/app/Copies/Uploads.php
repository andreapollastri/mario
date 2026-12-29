<?php

namespace App\Copies;

use App\MariaDb\Copy\DumpFile;
use App\MariaDb\Copy\DumpReader;
use App\MariaDb\EngineException;
use App\Models\Backup;
use App\Models\Database;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Dumps that come from outside: in one request from the API, in pieces from the browser. They become
 * copies of the database, to be restored like the others.
 */
class Uploads
{
    public function __construct(private BackupStore $store, private Backups $backups) {}

    /**
     * Add a piece to an upload. Returns the bytes received so far.
     *
     * @param  resource  $body
     */
    public function append(Database $database, User $user, string $id, int $offset, int $total, $body): int
    {
        if (! Str::isUuid($id)) {
            throw ValidationException::withMessages(['upload' => 'That is not an upload.']);
        }
        $this->refuseTooBig($total);
        $path = $this->path($database, $user, $id);

        if ($offset === 0) {
            $this->store->ensureRoom($total);
            @unlink($path);
        } elseif (! is_file($path) || filesize($path) !== $offset) {
            throw ValidationException::withMessages(['upload' => 'A piece is missing: start the upload again.']);
        }

        $received = $this->write($path, $body, $total - $offset);

        return $offset + $received;
    }

    /** @param  ?int  $keepDays  null: until somebody deletes it */
    public function finish(Database $database, User $user, string $id, string $name, ?string $note = null, ?int $keepDays = null): Backup
    {
        return $this->register($database, $user, $this->path($database, $user, $id), $name, $note, $keepDays);
    }

    /** @param  resource  $body */
    public function receive(Database $database, User $user, $body, string $name, ?string $note = null): Backup
    {
        $path = $this->store->temporary('.upload');
        $this->write($path, $body, (int) config('mario.backups.max_upload_bytes'));

        return $this->register($database, $user, $path, $name, $note);
    }

    /** @param  resource  $body */
    private function write(string $path, $body, int $most): int
    {
        $out = fopen($path, 'ab') ?: throw new EngineException('The folder of the copies cannot be written.');
        $received = stream_copy_to_stream($body, $out, $most + 1);
        fclose($out);

        if ($received === false || $received > $most) {
            @unlink($path);
            throw ValidationException::withMessages(['file' => $received === false ? 'The upload stopped half way.' : 'The file is larger than it said, or than '.Format::bytes((int) config('mario.backups.max_upload_bytes')).'.']);
        }

        return $received;
    }

    private function register(Database $database, User $user, string $temporary, string $name, ?string $note, ?int $keepDays = null): Backup
    {
        try {
            [$extension, $rawSize] = $this->looksLikeDump($temporary);
        } catch (ValidationException $e) {
            @unlink($temporary);

            throw $e;
        }

        $path = $this->store->name($database->name, $extension);
        rename($temporary, $this->store->create($path));
        $file = $this->store->absolute($path);
        chmod($file, 0600);

        // Without a manifest: only a copy made here says which tables and rows it has.
        return $this->backups->record($database, $path, new DumpFile((int) filesize($file), $rawSize, (string) hash_file('sha256', $file), []), [
            'kind' => 'upload', 'keep_days' => $keepDays, 'note' => $note ?? mb_strimwidth(basename($name), 0, 200, '…'), 'user' => $user,
        ]);
    }

    /**
     * SQL, or SQL in a gzip or in a .zip.
     *
     * @return array{0: string, 1: int} the extension of the file, and the bytes of SQL in it when it says so
     */
    private function looksLikeDump(string $path): array
    {
        if (! is_file($path) || filesize($path) === 0) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }

        try {
            $dump = new DumpReader($path);
            $head = $dump->head();
            $about = [$dump->extension(), $dump->rawSize()];
        } catch (EngineException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        if (str_contains($head, "\0") || preg_match('~(?:^|\n)\s*(?:--|/\*|CREATE|INSERT|DROP|SET|USE|BEGIN|START|REPLACE|LOCK|DELIMITER)~i', $head) !== 1) {
            throw ValidationException::withMessages(['file' => 'This does not look like an SQL dump: use a .sql, .sql.gz or .zip file, with SQL like the one mariadb-dump and mysqldump write.']);
        }

        return $about;
    }

    private function path(Database $database, User $user, string $id): string
    {
        File::ensureDirectoryExists($this->store->root().'/.tmp', 0700);

        return $this->store->root()."/.tmp/upload-{$database->id}-{$user->id}-{$id}";
    }

    private function refuseTooBig(int $total): void
    {
        if ($total < 1 || $total > (int) config('mario.backups.max_upload_bytes')) {
            throw ValidationException::withMessages(['file' => 'A dump can be up to '.Format::bytes((int) config('mario.backups.max_upload_bytes')).'.']);
        }
    }
}
