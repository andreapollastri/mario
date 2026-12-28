<?php

namespace App\Copies;

use App\MariaDb\Copy\DumpFile;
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

    public function finish(Database $database, User $user, string $id, string $name, ?string $note = null): Backup
    {
        return $this->register($database, $user, $this->path($database, $user, $id), $name, $note);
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

    private function register(Database $database, User $user, string $temporary, string $name, ?string $note): Backup
    {
        try {
            $gzip = $this->looksLikeDump($temporary);
        } catch (ValidationException $e) {
            @unlink($temporary);

            throw $e;
        }

        $path = $this->store->name($database->name, $gzip ? '.sql.gz' : '.sql');
        rename($temporary, $this->store->create($path));
        $file = $this->store->absolute($path);
        chmod($file, 0600);

        // Without a manifest: only a copy made here says which tables and rows it has.
        return $this->backups->record($database, $path, new DumpFile((int) filesize($file), $gzip ? 0 : (int) filesize($file), (string) hash_file('sha256', $file), []), [
            'kind' => 'upload', 'note' => $note ?? mb_strimwidth(basename($name), 0, 200, '…'), 'user' => $user,
        ]);
    }

    /** SQL, or SQL in a gzip. Returns whether it is a gzip. */
    private function looksLikeDump(string $path): bool
    {
        if (! is_file($path) || filesize($path) === 0) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }

        $magic = (string) file_get_contents($path, length: 4);
        $gzip = str_starts_with($magic, "\x1f\x8b");
        $handle = gzopen($path, 'rb');
        $head = $handle === false ? '' : (string) gzread($handle, 65_536);
        $handle !== false && gzclose($handle);

        if (str_contains($head, "\0") || preg_match('~(?:^|\n)\s*(?:--|/\*|CREATE|INSERT|DROP|SET|USE|BEGIN|START|REPLACE|LOCK|DELIMITER)~i', $head) !== 1) {
            throw ValidationException::withMessages(['file' => str_starts_with($magic, 'PK') || str_starts_with($magic, 'BZh') || str_starts_with($magic, "\xFD7zX") || str_starts_with($magic, "\x28\xB5\x2F\xFD")
                ? 'Compress the dump with gzip, or upload the .sql file.'
                : 'This does not look like an SQL dump: use a .sql or .sql.gz file, like the ones mariadb-dump and mysqldump write.']);
        }

        return $gzip;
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
