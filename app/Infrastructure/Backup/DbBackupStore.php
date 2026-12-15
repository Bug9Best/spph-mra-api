<?php

namespace App\Infrastructure\Backup;

use App\Domain\Backup\BackupException;
use App\Domain\Backup\BackupFormat;
use App\Domain\Backup\BackupStore;
use App\Domain\Shared\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The backup file written and read with the database connection (no mysqldump), as legacy did. A restore runs
 * every line as its own prepared statement, so a crafted line can never chain a second statement.
 */
final class DbBackupStore implements BackupStore
{
    private const SAFETY_PREFIX = 'pre_restore';

    private const KEEP = 5;

    public function __construct(private Clock $clock, private string $directory, private string $version) {}

    public function write(bool $withIcd, callable $write): array
    {
        $hash = hash_init('sha256');
        $out = function (string $text) use ($hash, $write): void {
            hash_update($hash, $text);
            $write($text);
        };
        $tables = $this->tables($withIcd);
        $out(BackupFormat::header($this->version, $this->clock->now()->format('Y-m-d H:i:s'), $tables));

        $pdo = DB::connection()->getPdo();
        $counts = [];
        foreach ($tables as $table) {
            $columns = Schema::getColumns($table);
            $names = array_column($columns, 'name');
            $binary = [];
            foreach ($columns as $c) {
                $binary[$c['name']] = preg_match('/blob|binary/i', (string) ($c['type'] ?? $c['type_name'])) === 1;
            }
            $columnList = '`'.implode('`,`', $names).'`';
            $out("DELETE FROM `$table`;\n");
            $batch = [];
            $size = 0;
            $flush = function () use (&$batch, &$size, $table, $columnList, $out): void {
                if ($batch !== []) {
                    $out("INSERT INTO `$table` ($columnList) VALUES ".implode(',', $batch).";\n");
                    $batch = [];
                    $size = 0;
                }
            };
            $n = 0;
            foreach (DB::table($table)->cursor() as $row) {
                $values = [];
                foreach ($names as $name) {
                    $v = $row->{$name};
                    $values[] = match (true) {
                        $v === null => 'NULL',
                        $binary[$name] => $v === '' ? "''" : '0x'.bin2hex((string) $v),
                        default => $pdo->quote((string) $v),
                    };
                }
                $tuple = '('.implode(',', $values).')';
                $batch[] = $tuple;
                $size += strlen($tuple);
                $n++;
                if (count($batch) >= BackupFormat::BATCH_ROWS || $size > BackupFormat::BATCH_BYTES) {
                    $flush();
                }
            }
            $flush();
            $counts[$table] = $n;
        }
        $write(BackupFormat::FOOTER.hash_final($hash)."\n");

        return $counts;
    }

    public function restore(string $path): array
    {
        $skip = array_flip(BackupFormat::skippedTables(true));
        $allowed = array_flip($this->tables(true));
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new BackupException('เปิดไฟล์ไม่ได้');
        }
        $rows = [];
        $skipped = [];
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($stream, $skip, $allowed, &$rows, &$skipped): void {
                $lineNumber = 0;
                while (($line = fgets($stream)) !== false) {
                    $lineNumber++;
                    $line = rtrim($line, "\r\n");
                    $statement = BackupFormat::statement($line, $lineNumber);
                    if ($statement === null) {
                        continue;
                    }
                    $table = $statement['table'];
                    if (isset($skip[$table])) {
                        $skipped[$table] = true;

                        continue;
                    }
                    if (! isset($allowed[$table])) {
                        throw new BackupException("ไม่พบตาราง `$table` ในฐานข้อมูลนี้ (ต้องติดตั้งโครงสร้างฐานข้อมูลให้ครบก่อน)");
                    }
                    $affected = DB::affectingStatement($line);
                    $rows[$table] = $statement['insert'] ? ($rows[$table] ?? 0) + $affected : 0;
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
            fclose($stream);
        }

        return ['rows' => $rows, 'skipped' => array_keys($skipped)];
    }

    public function saveSafetyCopy(): string
    {
        if (! is_dir($this->directory) && ! mkdir($this->directory, 0750, true) && ! is_dir($this->directory)) {
            throw new BackupException('สร้างโฟลเดอร์เก็บไฟล์สำรองไม่ได้');
        }
        $name = self::SAFETY_PREFIX.'_'.$this->clock->now()->format('Ymd_His').'.sql';
        $stream = fopen($this->directory.DIRECTORY_SEPARATOR.$name, 'wb');
        if ($stream === false) {
            throw new BackupException('เขียนไฟล์สำรองอัตโนมัติไม่ได้');
        }
        try {
            $this->write(true, function (string $text) use ($stream): void {
                fwrite($stream, $text);
            });
        } finally {
            fclose($stream);
        }
        foreach (array_slice($this->files(), self::KEEP) as $old) {
            @unlink($old);
        }

        return $name;
    }

    public function safetyCopies(): array
    {
        return array_map(fn (string $file) => [
            'name' => basename($file),
            'size' => (int) filesize($file),
            'created_at' => date('Y-m-d H:i:s', (int) filemtime($file)),
        ], $this->files());
    }

    public function safetyCopyPath(string $name): ?string
    {
        if (preg_match('/^'.self::SAFETY_PREFIX.'_\d{8}_\d{6}\.sql$/', $name) !== 1) {
            return null;
        }
        $path = $this->directory.DIRECTORY_SEPARATOR.$name;

        return is_file($path) ? $path : null;
    }

    /** The tables of the database a backup holds, by name. @return list<string> */
    private function tables(bool $withIcd): array
    {
        $skip = BackupFormat::skippedTables($withIcd);
        $names = array_map(fn (array $t) => (string) $t['name'], Schema::getTables());
        $names = array_values(array_filter($names, fn (string $n) => ! in_array($n, $skip, true) && ! str_starts_with($n, 'sqlite_')));
        sort($names, SORT_STRING);

        return $names;
    }

    /** The safety copies, newest first. @return list<string> */
    private function files(): array
    {
        $files = glob($this->directory.DIRECTORY_SEPARATOR.self::SAFETY_PREFIX.'_*.sql') ?: [];
        rsort($files, SORT_STRING);

        return $files;
    }
}
