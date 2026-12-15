<?php

namespace App\Domain\Backup;

/**
 * The legacy MRA backup file (includes/backup_lib.php), kept byte-compatible so files move both ways:
 *
 *   -- MRA-BACKUP v1
 *   -- version: 3.2.0
 *   -- created: 2026-11-09 10:00:00
 *   -- tables: a,b,c
 *   DELETE FROM `a`;
 *   INSERT INTO `a` (`c1`,`c2`) VALUES (...),(...);
 *   -- END-MRA-BACKUP sha256:<hash of every byte above this line>
 *
 * Data only: a restore never changes the table structure, and accepts only those two statement shapes.
 */
final class BackupFormat
{
    public const MAGIC = '-- MRA-BACKUP v1';

    public const FOOTER = '-- END-MRA-BACKUP sha256:';

    /** Rows per INSERT, and the most bytes of values per INSERT, as legacy wrote them. */
    public const BATCH_ROWS = 200;

    public const BATCH_BYTES = 800000;

    /**
     * Tables never part of a backup nor touched by a restore: login history, migration bookkeeping (legacy and
     * Laravel) and Laravel's own runtime tables; the ICD code tables only on request (large static reference data).
     *
     * @return list<string>
     */
    public static function skippedTables(bool $withIcd): array
    {
        $skip = [
            'login_attempts', 'schema_migrations', 'migrations', 'sessions', 'cache', 'cache_locks',
            'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'personal_access_tokens',
        ];

        return $withIcd ? $skip : [...$skip, 'icd9', 'icd10'];
    }

    /** The four header lines. @param  list<string>  $tables */
    public static function header(string $version, string $created, array $tables): string
    {
        return self::MAGIC."\n-- version: $version\n-- created: $created\n-- tables: ".implode(',', $tables)."\n";
    }

    /**
     * Checks the marker and the checksum of a whole file, reading it line by line.
     *
     * @param  resource  $stream
     *
     * @throws BackupException
     */
    public static function verify($stream): BackupInfo
    {
        $first = fgets($stream);
        if ($first === false || rtrim($first) !== self::MAGIC) {
            throw new BackupException('ไม่ใช่ไฟล์สำรองของระบบ MRA');
        }
        rewind($stream);
        $hash = hash_init('sha256');
        $info = ['version' => '?', 'created' => '?', 'tables' => []];
        $footer = null;
        while (($line = fgets($stream)) !== false) {
            if (str_starts_with($line, self::FOOTER)) {
                $footer = trim(substr($line, strlen(self::FOOTER)));
                break;
            }
            hash_update($hash, $line);
            foreach (['version' => '-- version: ', 'created' => '-- created: ', 'tables' => '-- tables: '] as $key => $prefix) {
                if (str_starts_with($line, $prefix)) {
                    $value = trim(substr($line, strlen($prefix)));
                    $info[$key] = $key === 'tables' ? array_values(array_filter(explode(',', $value))) : $value;
                }
            }
        }
        if ($footer === null) {
            throw new BackupException('ไฟล์ไม่สมบูรณ์ (ไม่พบท้ายไฟล์) อาจดาวน์โหลดหรืออัปโหลดไม่ครบ');
        }
        if (! hash_equals(hash_final($hash), $footer)) {
            throw new BackupException('ไฟล์ถูกแก้ไขหรือเสียหาย (checksum ไม่ตรง)');
        }

        return new BackupInfo($info['version'], $info['created'], $info['tables']);
    }

    /**
     * The table a data line works on and whether it inserts; null for a comment or a blank line.
     *
     * @return array{table: string, insert: bool}|null
     *
     * @throws BackupException a line of any other shape
     */
    public static function statement(string $line, int $lineNumber): ?array
    {
        if ($line === '' || str_starts_with($line, '--')) {
            return null;
        }
        if (preg_match('/^DELETE FROM `([A-Za-z0-9_]+)`;$/', $line, $m) === 1) {
            return ['table' => $m[1], 'insert' => false];
        }
        if (preg_match('/^INSERT INTO `([A-Za-z0-9_]+)` \(`[A-Za-z0-9_`,]+`\) VALUES \(.*\);$/s', $line, $m) === 1) {
            return ['table' => $m[1], 'insert' => true];
        }
        throw new BackupException("บรรทัด $lineNumber ไม่อยู่ในรูปแบบที่อนุญาต");
    }
}
