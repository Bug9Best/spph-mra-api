<?php

namespace App\Application\Mra;

use App\Domain\Master\Department;
use App\Domain\Master\DepartmentRepository;
use App\Domain\Master\RemarkRepository;
use App\Domain\Master\RemarkScope;
use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffMember;
use App\Domain\Master\StaffRepository;
use App\Domain\Master\Ward;
use App\Domain\Master\WardRepository;
use App\Domain\Mra\IpdAuditRepository;
use App\Domain\Mra\IpdTopic;

/** Everything the IPD audit form offers to pick from, in one call. */
final class IpdFormOptions
{
    public function __construct(
        private IpdAuditRepository $audits,
        private DepartmentRepository $departments,
        private WardRepository $wards,
        private StaffRepository $staff,
        private RemarkRepository $remarks,
    ) {}

    /**
     * @return array{
     *     topics: list<IpdTopic>,
     *     departments: list<Department>,
     *     wards: list<Ward>,
     *     doctors: list<StaffMember>,
     *     nurses: list<StaffMember>,
     *     remarks: array<int, list<string>>,
     * }
     */
    public function get(): array
    {
        $wards = $this->wards->all();
        usort($wards, fn (Ward $a, Ward $b) => strcmp($a->name, $b->name));

        return [
            'topics' => $this->audits->topics(),
            'departments' => $this->departments->all(),
            'wards' => $wards,
            'doctors' => $this->staff->active(StaffGroup::Doctors),
            'nurses' => $this->staff->active(StaffGroup::Nurses),
            'remarks' => $this->remarks->textsByTopic(RemarkScope::Ipd),
        ];
    }
}
