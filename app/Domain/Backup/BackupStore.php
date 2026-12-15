<?php

namespace App\Domain\Backup;

/** Writes the whole database as a backup file, restores one, and keeps the safety copies made before a restore. */
interface BackupStore
{
    /**
     * Streams a backup through $write.
     *
     * @param  callable(string): void  $write
     * @return array<string, int> rows per table
     */
    public function write(bool $withIcd, callable $write): array;

    /**
     * Replaces the data with a verified file's, in one transaction: nothing changes if any line fails.
     * Lines for tables a backup never holds (BackupFormat::skippedTables) are passed over.
     *
     * @return array{rows: array<string, int>, skipped: list<string>}
     *
     * @throws BackupException
     */
    public function restore(string $path): array;

    /** Saves a full backup (ICD tables included) as a safety copy; keeps the newest five. Returns its name. */
    public function saveSafetyCopy(): string;

    /** Newest first. @return list<array{name: string, size: int, created_at: string}> */
    public function safetyCopies(): array;

    /** The file of a safety copy, or null when the name is not one. */
    public function safetyCopyPath(string $name): ?string;
}
