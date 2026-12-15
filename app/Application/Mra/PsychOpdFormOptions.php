<?php

namespace App\Application\Mra;

use App\Domain\Master\Auditor;
use App\Domain\Master\AuditorRepository;
use App\Domain\Master\Department;
use App\Domain\Master\DepartmentRepository;
use App\Domain\Master\Profession;
use App\Domain\Master\RemarkRepository;
use App\Domain\Master\RemarkScope;
use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffMember;
use App\Domain\Master\StaffRepository;
use App\Domain\Mra\OpdTopic;
use App\Domain\Mra\PsychOpdAuditRepository;

/**
 * Everything the Psych OPD form offers to pick from, in one call: the auditor list holds doctors, nurses
 * and coders, as on the legacy form, and the rehab rows pick from the Psych auditors by profession.
 */
final class PsychOpdFormOptions
{
    public function __construct(
        private PsychOpdAuditRepository $audits,
        private DepartmentRepository $departments,
        private StaffRepository $staff,
        private AuditorRepository $auditors,
        private RemarkRepository $remarks,
    ) {}

    /**
     * @return array{
     *     topics: list<OpdTopic>,
     *     departments: list<Department>,
     *     doctors: list<StaffMember>,
     *     nurses: list<StaffMember>,
     *     coders: list<StaffMember>,
     *     professions: list<Profession>,
     *     auditors: list<Auditor>,
     *     remarks: array<int, list<string>>,
     * }
     */
    public function get(): array
    {
        $auditors = array_values(array_filter($this->auditors->all(), fn (Auditor $a) => $a->active));
        usort($auditors, fn (Auditor $a, Auditor $b) => strcmp($a->name, $b->name));

        return [
            'topics' => $this->audits->topics(),
            'departments' => $this->departments->all(),
            'doctors' => $this->staff->active(StaffGroup::Doctors),
            'nurses' => $this->staff->active(StaffGroup::Nurses),
            'coders' => $this->staff->active(StaffGroup::Coders),
            'professions' => $this->auditors->professions(),
            'auditors' => $auditors,
            'remarks' => $this->remarks->textsByTopic(RemarkScope::Opd),
        ];
    }
}
