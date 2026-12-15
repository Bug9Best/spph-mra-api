<?php

namespace App\Application\Master;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffMember;
use App\Domain\Master\StaffRepository;

final class ManageStaff
{
    public function __construct(private StaffRepository $staff) {}

    /** @return list<StaffMember> */
    public function list(StaffGroup $group): array
    {
        return $this->staff->all($group);
    }

    public function save(StaffGroup $group, ?int $id, string $name): StaffMember
    {
        if ($id !== null) {
            $this->staff->find($group, $id) ?? throw new NotFoundException;
        }

        return $this->staff->save($group, new StaffMember($id, trim($name)));
    }

    public function delete(StaffGroup $group, int $id): void
    {
        $this->staff->find($group, $id) ?? throw new NotFoundException;
        $this->staff->delete($group, $id);
    }
}
