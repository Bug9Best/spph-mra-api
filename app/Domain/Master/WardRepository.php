<?php

namespace App\Domain\Master;

interface WardRepository
{
    /** Sorted by department name, then ward name. @return list<Ward> */
    public function all(): array;

    public function find(int $id): ?Ward;

    public function save(Ward $ward): Ward;

    public function delete(int $id): void;
}
