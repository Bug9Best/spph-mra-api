<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitRound;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\IcdType;
use App\Domain\Master\Department;
use App\Domain\Master\DepartmentRepository;
use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffMember;
use App\Domain\Master\StaffRepository;
use App\Domain\Master\Ward;
use App\Domain\Master\WardRepository;

/** What the standalone ICD audit form (A2 OPD / A4 IPD) offers to pick from; wards only on A4. */
final class HaitIcdFormOptions
{
    public function __construct(
        private HaitOpdRepository $hait,
        private DepartmentRepository $departments,
        private WardRepository $wards,
        private StaffRepository $staff,
    ) {}

    /**
     * @return array{
     *     departments: list<Department>,
     *     wards: list<Ward>,
     *     doctors: list<StaffMember>,
     *     nurses: list<StaffMember>,
     *     coders: list<StaffMember>,
     *     rounds: list<HaitRound>,
     *     icd_types: list<array{type: string, assessments: array<string, string>}>,
     *     reasons: array<string, list<array{code: string, text: string}>>,
     * }
     */
    public function get(HaitScope $scope, ?int $keepRoundId = null): array
    {
        return [
            'departments' => $this->departments->all(),
            'wards' => $scope === HaitScope::Ipd ? $this->wards->all() : [],
            'doctors' => $this->staff->active(StaffGroup::Doctors),
            'nurses' => $this->staff->active(StaffGroup::Nurses),
            'coders' => $this->staff->active(StaffGroup::Coders),
            'rounds' => $this->hait->rounds($scope, $keepRoundId),
            'icd_types' => array_map(fn (IcdType $t) => ['type' => $t->value, 'assessments' => $t->assessments()], IcdType::forScope($scope)),
            'reasons' => $this->hait->errorReasons(),
        ];
    }
}
