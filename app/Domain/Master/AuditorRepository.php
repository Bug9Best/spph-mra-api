<?php

namespace App\Domain\Master;

interface AuditorRepository
{
    /** Sorted by profession name, then auditor name. @return list<Auditor> */
    public function all(): array;

    public function find(int $id): ?Auditor;

    public function save(Auditor $auditor): Auditor;

    public function delete(int $id): void;

    /** Active professions, sorted by name. @return list<Profession> */
    public function professions(): array;

    public function professionExists(int $id): bool;
}
