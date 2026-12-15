<?php

namespace App\Domain\Import;

/** One uploaded file and what became of its rows: still waiting (no score yet) or audited since. */
final class ImportBatch
{
    public function __construct(
        public int $id,
        public ?ImportScope $scope,
        public string $filename,
        public int $totalRows,
        public int $imported,
        public int $duplicates,
        public ?string $createdBy,
        public string $createdAt,
        public int $pending,
        public int $audited,
    ) {}
}
