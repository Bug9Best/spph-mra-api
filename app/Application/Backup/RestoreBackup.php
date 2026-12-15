<?php

namespace App\Application\Backup;

use App\Domain\Backup\BackupException;
use App\Domain\Backup\BackupFormat;
use App\Domain\Backup\BackupStore;
use Illuminate\Support\Facades\Log;

/**
 * Restores an uploaded backup as legacy admin/backup.php did: the marker and checksum are checked first,
 * then the current data is saved as a safety copy, then the file is applied in one transaction.
 */
final class RestoreBackup
{
    public function __construct(private BackupStore $store) {}

    /**
     * @return array{version: string, created: string, safety_copy: string, rows: array<string, int>, skipped: list<string>}
     *
     * @throws BackupException
     */
    public function run(string $path, int $userId): array
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new BackupException('เปิดไฟล์ไม่ได้');
        }
        try {
            $info = BackupFormat::verify($stream);
        } finally {
            fclose($stream);
        }
        $safety = $this->store->saveSafetyCopy();
        $result = $this->store->restore($path);
        Log::warning('[MRA] backup restored', ['user_id' => $userId, 'backup_created' => $info->created, 'safety_copy' => $safety]);

        return ['version' => $info->version, 'created' => $info->created, 'safety_copy' => $safety, ...$result];
    }
}
