<?php

namespace App\Application\Mra;

use App\Domain\Master\Department;
use App\Domain\Master\DepartmentRepository;
use App\Domain\Master\RemarkRepository;
use App\Domain\Master\RemarkScope;
use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffMember;
use App\Domain\Master\StaffRepository;
use App\Domain\Mra\OpdAuditRepository;
use App\Domain\Mra\OpdTopic;

/** Everything the OPD audit form offers to pick from, in one call. Coders can audit OPD cases too. */
final class OpdFormOptions
{
    public function __construct(
        private OpdAuditRepository $audits,
        private DepartmentRepository $departments,
        private StaffRepository $staff,
        private RemarkRepository $remarks,
    ) {}

    /**
     * @return array{
     *     topics: list<OpdTopic>,
     *     departments: list<Department>,
     *     doctors: list<StaffMember>,
     *     nurses: list<StaffMember>,
     *     coders: list<StaffMember>,
     *     remarks: array<int, list<string>>,
     * }
     */
    public function get(): array
    {
        return [
            'topics' => $this->audits->topics(),
            'departments' => $this->departments->all(),
            'doctors' => $this->staff->active(StaffGroup::Doctors),
            'nurses' => $this->staff->active(StaffGroup::Nurses),
            'coders' => $this->staff->active(StaffGroup::Coders),
            'remarks' => $this->remarks->textsByTopic(RemarkScope::Opd),
        ];
    }
}
