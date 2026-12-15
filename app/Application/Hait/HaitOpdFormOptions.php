<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitRound;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\HaitTopic;
use App\Domain\Hait\IcdType;
use App\Domain\Master\Department;
use App\Domain\Master\DepartmentRepository;
use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffMember;
use App\Domain\Master\StaffRepository;

/** Everything the HAIT OPD form (A1 + A2) offers to pick from, in one call; the auditor is a doctor or a nurse, as on the legacy form. */
final class HaitOpdFormOptions
{
    public function __construct(
        private HaitOpdRepository $visits,
        private HaitSettings $settings,
        private DepartmentRepository $departments,
        private StaffRepository $staff,
    ) {}

    /**
     * @return array{
     *     topics: list<HaitTopic>,
     *     departments: list<Department>,
     *     doctors: list<StaffMember>,
     *     nurses: list<StaffMember>,
     *     coders: list<StaffMember>,
     *     rounds: list<HaitRound>,
     *     remarks: array<int, list<string>>,
     *     icd_types: list<array{type: string, assessments: array<string, string>}>,
     *     reasons: array<string, list<array{code: string, text: string}>>,
     *     pass_percent: float,
     * }
     */
    public function get(?int $keepRoundId = null): array
    {
        return [
            'topics' => $this->visits->topics(HaitScope::Opd),
            'departments' => $this->departments->all(),
            'doctors' => $this->staff->active(StaffGroup::Doctors),
            'nurses' => $this->staff->active(StaffGroup::Nurses),
            'coders' => $this->staff->active(StaffGroup::Coders),
            'rounds' => $this->visits->rounds(HaitScope::Opd, $keepRoundId),
            'remarks' => $this->visits->remarks(),
            'icd_types' => array_map(fn (IcdType $t) => ['type' => $t->value, 'assessments' => $t->assessments()], IcdType::forScope(HaitScope::Opd)),
            'reasons' => $this->visits->errorReasons(),
            'pass_percent' => $this->settings->passPercent(),
        ];
    }
}
