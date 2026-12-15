<?php

namespace App\Application\Master;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\DepartmentRepository;
use App\Domain\Master\Ward;
use App\Domain\Master\WardRepository;
use App\Domain\Shared\DomainException;

final class ManageWards
{
    public function __construct(private WardRepository $wards, private DepartmentRepository $departments) {}

    /** @return list<Ward> */
    public function list(): array
    {
        return $this->wards->all();
    }

    public function save(?int $id, string $name, ?int $departmentId): Ward
    {
        if ($departmentId !== null && $this->departments->find($departmentId) === null) {
            throw new DomainException('ไม่พบแผนกที่เลือก', 'department_id');
        }
        if ($id !== null) {
            $this->wards->find($id) ?? throw new NotFoundException;
        }

        return $this->wards->save(new Ward($id, trim($name), $departmentId));
    }

    public function delete(int $id): void
    {
        $this->wards->find($id) ?? throw new NotFoundException;
        $this->wards->delete($id);
    }
}
