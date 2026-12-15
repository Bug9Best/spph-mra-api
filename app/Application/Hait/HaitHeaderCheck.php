<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffRepository;
use App\Domain\Master\WardRepository;
use App\Domain\Shared\DomainException;

/**
 * The people and round a HAIT form header points at, checked as the legacy hait_opt_master_id() / hait_opt_round_id():
 * the auditor is a doctor or a nurse (an id held by both cannot tell who), the others exist, and the round belongs
 * to the form's scope and is open, unless the form already had it.
 */
final class HaitHeaderCheck
{
    public function __construct(
        private StaffRepository $staff,
        private WardRepository $wards,
        private HaitOpdRepository $hait,
    ) {}

    public function auditor(int $id): void
    {
        $lists = ($this->staff->find(StaffGroup::Doctors, $id) !== null ? 1 : 0)
            + ($this->staff->find(StaffGroup::Nurses, $id) !== null ? 1 : 0);
        if ($lists === 0) {
            throw new DomainException('ไม่พบผู้ตรวจสอบที่เลือก', 'auditor_id');
        }
        if ($lists > 1) {
            throw new DomainException('รหัสผู้ตรวจนี้ซ้ำกันระหว่างรายชื่อแพทย์และพยาบาล จึงระบุตัวผู้ตรวจไม่ได้ กรุณาติดต่อผู้ดูแลระบบ', 'auditor_id');
        }
    }

    public function doctor(?int $id): void
    {
        if ($id !== null && $this->staff->find(StaffGroup::Doctors, $id) === null) {
            throw new DomainException('ไม่พบแพทย์ที่เลือก', 'doctor_id');
        }
    }

    public function coder(?int $id): void
    {
        if ($id !== null && $this->staff->find(StaffGroup::Coders, $id) === null) {
            throw new DomainException('ไม่พบผู้ให้รหัสที่เลือก', 'coder_id');
        }
    }

    public function ward(?int $id): void
    {
        if ($id !== null && $this->wards->find($id) === null) {
            throw new DomainException('ไม่พบหอผู้ป่วยที่เลือก', 'ward_id');
        }
    }

    public function round(?int $id, HaitScope $scope, ?int $savedId): void
    {
        if ($id === null) {
            return;
        }
        $round = $this->hait->round($id);
        if ($round === null || $round->scope !== $scope) {
            throw new DomainException('ไม่พบรอบการตรวจที่เลือก', 'round_id');
        }
        if ($round->status !== 'open' && $id !== $savedId) {
            throw new DomainException('รอบการตรวจที่เลือกไม่ได้เปิดอยู่', 'round_id');
        }
    }

    /** The reason codes of each assessment letter, for IcdAudit::check(). @return array<string, list<string>> */
    public function reasonCodes(): array
    {
        return array_map(fn (array $list) => array_column($list, 'code'), $this->hait->errorReasons());
    }
}
