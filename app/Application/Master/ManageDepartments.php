<?php

namespace App\Application\Master;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\Department;
use App\Domain\Master\DepartmentRepository;
use App\Domain\Shared\DomainException;

final class ManageDepartments
{
    public function __construct(private DepartmentRepository $departments) {}

    /** @return list<Department> */
    public function list(): array
    {
        return $this->departments->all();
    }

    public function save(?int $id, string $code, string $name): Department
    {
        $code = trim($code);
        if ($this->departments->codeTaken($code, $id)) {
            throw new DomainException('รหัสคลินิกนี้มีอยู่แล้ว', 'code');
        }
        if ($id !== null) {
            $this->departments->find($id) ?? throw new NotFoundException;
        }

        return $this->departments->save(new Department($id, $code, trim($name)));
    }

    public function delete(int $id): void
    {
        $this->departments->find($id) ?? throw new NotFoundException;
        $this->departments->delete($id);
    }
}
