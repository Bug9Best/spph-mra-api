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
use App\Domain\Master\Ward;
use App\Domain\Master\WardRepository;
use App\Domain\Mra\IpdTopic;
use App\Domain\Mra\PsychAuditRepository;

/**
 * Everything the Psych IPD form offers to pick from, in one call. The co-auditors and the rehab auditors
 * come from the Psych auditor list, each with a profession, so the form filters them by the profession chosen.
 */
final class PsychFormOptions
{
    public function __construct(
        private PsychAuditRepository $audits,
        private DepartmentRepository $departments,
        private WardRepository $wards,
        private StaffRepository $staff,
        private AuditorRepository $auditors,
        private RemarkRepository $remarks,
    ) {}

    /**
     * @return array{
     *     topics: list<IpdTopic>,
     *     departments: list<Department>,
     *     wards: list<Ward>,
     *     doctors: list<StaffMember>,
     *     nurses: list<StaffMember>,
     *     professions: list<Profession>,
     *     auditors: list<Auditor>,
     *     remarks: array<int, list<string>>,
     * }
     */
    public function get(): array
    {
        $wards = $this->wards->all();
        usort($wards, fn (Ward $a, Ward $b) => strcmp($a->name, $b->name));
        $auditors = array_values(array_filter($this->auditors->all(), fn (Auditor $a) => $a->active));
        usort($auditors, fn (Auditor $a, Auditor $b) => strcmp($a->name, $b->name));

        return [
            'topics' => $this->audits->topics(),
            'departments' => $this->departments->all(),
            'wards' => $wards,
            'doctors' => $this->staff->active(StaffGroup::Doctors),
            'nurses' => $this->staff->active(StaffGroup::Nurses),
            'professions' => $this->auditors->professions(),
            'auditors' => $auditors,
            'remarks' => $this->remarks->textsByTopic(RemarkScope::Ipd),
        ];
    }
}
