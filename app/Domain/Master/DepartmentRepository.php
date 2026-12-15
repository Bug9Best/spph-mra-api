<?php

namespace App\Domain\Master;

interface DepartmentRepository
{
    /** Sorted by code. @return list<Department> */
    public function all(): array;

    public function find(int $id): ?Department;

    public function save(Department $department): Department;

    public function delete(int $id): void;

    public function codeTaken(string $code, ?int $exceptId = null): bool;
}
