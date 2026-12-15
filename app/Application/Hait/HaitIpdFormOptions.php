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
use App\Domain\Master\Ward;
use App\Domain\Master\WardRepository;

/** Everything the IPD form (A3 + A4) offers to pick from. The legacy A3 has no standard remarks: they are typed. */
final class HaitIpdFormOptions
{
    public function __construct(
        private HaitOpdRepository $hait,
        private HaitSettings $settings,
        private DepartmentRepository $departments,
        private WardRepository $wards,
        private StaffRepository $staff,
    ) {}

    /**
     * @return array{
     *     topics: list<HaitTopic>,
     *     departments: list<Department>,
     *     wards: list<Ward>,
     *     doctors: list<StaffMember>,
     *     nurses: list<StaffMember>,
     *     coders: list<StaffMember>,
     *     rounds: list<HaitRound>,
     *     icd_types: list<array{type: string, assessments: array<string, string>}>,
     *     reasons: array<string, list<array{code: string, text: string}>>,
     *     pass_percent: float,
     * }
     */
    public function get(?int $keepRoundId = null): array
    {
        return [
            'topics' => $this->hait->topics(HaitScope::Ipd),
            'departments' => $this->departments->all(),
            'wards' => $this->wards->all(),
            'doctors' => $this->staff->active(StaffGroup::Doctors),
            'nurses' => $this->staff->active(StaffGroup::Nurses),
            'coders' => $this->staff->active(StaffGroup::Coders),
            'rounds' => $this->hait->rounds(HaitScope::Ipd, $keepRoundId),
            'icd_types' => array_map(fn (IcdType $t) => ['type' => $t->value, 'assessments' => $t->assessments()], IcdType::forScope(HaitScope::Ipd)),
            'reasons' => $this->hait->errorReasons(),
            'pass_percent' => $this->settings->passPercent(),
        ];
    }
}
