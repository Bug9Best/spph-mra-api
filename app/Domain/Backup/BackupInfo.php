<?php

namespace App\Domain\Backup;

/** What a verified backup file says about itself. */
final class BackupInfo
{
    /** @param  list<string>  $tables */
    public function __construct(
        public string $version,
        public string $created,
        public array $tables,
    ) {}
}
