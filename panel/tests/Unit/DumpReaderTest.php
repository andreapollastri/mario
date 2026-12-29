<?php

namespace Tests\Unit;

use App\MariaDb\Copy\DumpReader;
use App\MariaDb\EngineException;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class DumpReaderTest extends TestCase
{
    private const string SQL = "-- A dump\nCREATE TABLE a (id INT);\nINSERT INTO a VALUES (1);\n";

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        File::ensureDirectoryExists($this->folder = sys_get_temp_dir().'/mario-reader-'.getmypid());
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->folder));
    }

    /** @param  array<string, string>  $files */
    private function zip(array $files, ?string $password = null, int $method = ZipArchive::CM_DEFLATE): string
    {
        $zip = new ZipArchive;
        $zip->open($path = $this->folder.'/'.uniqid().'.zip', ZipArchive::CREATE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
            $zip->setCompressionName($name, $method);
            if ($password !== null) {
                $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password);
            }
        }
        $zip->close();

        return $path;
    }

    private function file(string $contents): string
    {
        file_put_contents($path = $this->folder.'/'.uniqid(), $contents);

        return $path;
    }

    private function read(string $path): string
    {
        return implode('', iterator_to_array((new DumpReader($path))->lines(), false));
    }

    private function refusal(string $path): string
    {
        try {
            $this->read($path);
        } catch (EngineException $e) {
            return $e->getMessage();
        }
        $this->fail('It was read.');
    }

    public function test_the_same_lines_come_out_of_sql_gzip_and_zip(): void
    {
        foreach (['.sql' => [$this->file(self::SQL), strlen(self::SQL)], '.sql.gz' => [$this->file((string) gzencode(self::SQL)), 0], '.zip' => [$this->zip(['dump.sql' => self::SQL]), strlen(self::SQL)]] as $extension => [$path, $size]) {
            $reader = new DumpReader($path);
            $this->assertSame($extension, $reader->extension());
            $this->assertSame($size, $reader->rawSize(), $extension);
            $this->assertSame(self::SQL, $reader->head(), $extension);
            $this->assertSame(self::SQL, $this->read($path), $extension);
        }
    }

    public function test_what_is_beside_the_sql_of_a_zip_does_not_count(): void
    {
        $this->assertSame(self::SQL, $this->read($this->zip(['folder/Shop.SQL' => self::SQL, 'folder/readme.txt' => 'hi', '__MACOSX/folder/._Shop.SQL' => 'x', 'folder/._Shop.SQL' => 'x'])));
    }

    public function test_a_zip_that_cannot_be_read_says_why(): void
    {
        $this->assertStringContainsString('no .sql file', $this->refusal($this->zip(['readme.txt' => 'hi'])));
        $this->assertStringContainsString('more than one', $this->refusal($this->zip(['a.sql' => self::SQL, 'b.sql' => self::SQL])));
        $this->assertStringContainsString('password', $this->refusal($this->zip(['a.sql' => self::SQL], 'secret')));
        $this->assertStringContainsString('PostgreSQL', $this->refusal($this->zip(['a.sql' => "--\n-- PostgreSQL database dump\n--\n"])));

        $whole = (string) file_get_contents($this->zip(['a.sql' => str_repeat(self::SQL, 100)]));
        $this->assertStringContainsString('its end is missing', $this->refusal($this->file(substr($whole, 0, (int) (strlen($whole) / 2)))));
    }

    public function test_a_zip_damaged_inside_is_not_taken_for_a_short_one(): void
    {
        $contents = (string) file_get_contents($this->zip(['a.sql' => implode('', array_map(fn (int $i): string => 'INSERT INTO a VALUES ('.md5((string) $i).");\n", range(1, 60_000)))]));
        $middle = (int) (strlen($contents) / 2);

        $this->assertStringContainsString('damaged', $this->refusal($this->file(substr_replace($contents, str_repeat("\xFF", 200), $middle, 200))));
    }
}
