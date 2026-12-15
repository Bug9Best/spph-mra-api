<?php

namespace App\Domain\Hait;

/** The icd10 and icd9 code tables, codes stored without dots. */
interface IcdCatalog
{
    /** The diagnosis code's title, or null when the exact code does not exist. */
    public function diagnosis(string $code): ?string;

    /** Up to $limit diagnosis codes that start with $prefix and are longer than it. @return list<string> */
    public function diagnosesUnder(string $prefix, int $limit): array;

    public function procedure(string $code): ?string;

    /** Codes or titles matching $query, codes that start with it first. @return list<array{code: string, description: string}> */
    public function search(string $query, bool $procedures, int $limit): array;
}
