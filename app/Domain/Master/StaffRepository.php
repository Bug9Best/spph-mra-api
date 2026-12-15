<?php

namespace App\Domain\Master;

interface StaffRepository
{
    /** Sorted by name. @return list<StaffMember> */
    public function all(StaffGroup $group): array;

    /** The members the audit forms offer, sorted by name. @return list<StaffMember> */
    public function active(StaffGroup $group): array;

    public function find(StaffGroup $group, int $id): ?StaffMember;

    public function save(StaffGroup $group, StaffMember $member): StaffMember;

    public function delete(StaffGroup $group, int $id): void;

    /**
     * How many of the doctor, nurse and coder lists hold this id. An audit stores only the auditor's id,
     * so an id held by more than one list cannot say whose audit it is.
     */
    public function listsHolding(int $id): int;
}
