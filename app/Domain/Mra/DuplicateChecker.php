<?php

namespace App\Domain\Mra;

interface DuplicateChecker
{
    public function check(DuplicateSystem $system, string $hn, string $key, string $name, int $excludeId): DuplicateReport;

    /**
     * Every record of every system, HN / AN-VN / name with their spaces squeezed, system by system in record order;
     * uid is the HAIT visit (session_uid) the record belongs to, when the table has one.
     *
     * @return list<array{system: DuplicateSystem, id: int, uid: int|null, hn: string, key: string, name: string}>
     */
    public function records(): array;
}
