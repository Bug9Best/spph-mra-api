<?php

namespace App\Domain\Hait;

use App\Domain\Shared\DomainException;

/**
 * A checked ICD audit form (A2 OPD / A4 IPD), as the legacy hait_parse_icd_rows(): blank rows without an
 * assessment are dropped, exactly one principal diagnosis is required, every letter must suit its code type,
 * and a reason must belong to its letter. Accuracy is the share of rows assessed Y.
 */
final class IcdAudit
{
    /** @param  list<IcdRow>  $rows  in type order, numbered from 1 */
    private function __construct(
        public array $rows,
        public int $totalCodes,
        public int $correctCodes,
        public float $accuracy,
    ) {}

    /**
     * @param  list<IcdRow>  $given
     * @param  array<string, list<string>>  $reasons  assessment letter => its reason codes
     * @param  callable(IcdRow): ?string  $hint  the letter the code tables suggest for the coder's code
     */
    public static function check(HaitScope $scope, array $given, array $reasons, callable $hint): self
    {
        $allowed = IcdType::forScope($scope);
        $byType = [];
        foreach ($given as $n => $row) {
            $line = $n + 1;
            if (! in_array($row->type, $allowed, true)) {
                throw new DomainException("แถวที่ {$line}: ชนิดรหัส ICD ไม่ถูกต้องสำหรับแบบฟอร์มนี้", 'icd');
            }
            $row->docCode = IcdCode::normalize($row->docCode) ?: null;
            $row->auditCode = IcdCode::normalize($row->auditCode) ?: null;
            if (($row->assessment ?? '') === '') {
                if ($row->isBlank()) {
                    continue;
                }
                throw new DomainException($row->type === IcdType::Principal
                    ? 'กรุณาเลือกผลการประเมินรหัสโรคหลัก'
                    : "แถวที่ {$line} (ชนิด {$row->type->value}): กรุณาเลือกผลการประเมิน หรือลบแถวที่ไม่ใช้", 'icd');
            }
            $letters = $row->type->assessments();
            if (! isset($letters[$row->assessment])) {
                throw new DomainException("แถวที่ {$line} (ชนิด {$row->type->value}): ผลการประเมิน {$row->assessment} ใช้กับรหัสชนิดนี้ไม่ได้", 'icd');
            }
            if (strlen((string) $row->docCode) > 20 || strlen((string) $row->auditCode) > 20) {
                throw new DomainException("แถวที่ {$line}: รหัสยาวเกินไป", 'icd');
            }
            if ($row->reason !== null && ($row->assessment === 'Y' || ! in_array($row->reason, $reasons[$row->assessment] ?? [], true))) {
                throw new DomainException("แถวที่ {$line}: เหตุผลที่เลือกไม่ตรงกับผลการประเมิน {$row->assessment}", 'icd');
            }
            $suggested = $row->docCode !== null ? $hint($row) : null;
            $row->hint = $suggested !== null && isset($letters[$suggested]) ? $suggested : null;
            $byType[$row->type->value][] = $row;
        }
        $principal = $byType[IcdType::Principal->value] ?? [];
        if ($principal === []) {
            throw new DomainException('กรุณาเลือกผลการประเมินรหัสโรคหลัก', 'icd');
        }
        if (count($principal) > 1) {
            throw new DomainException('รหัสโรคหลัก (ชนิด 1) มีได้เพียง 1 รายการ', 'icd');
        }

        $rows = [];
        foreach (IcdType::cases() as $type) {
            foreach ($byType[$type->value] ?? [] as $row) {
                $row->seq = count($rows) + 1;
                $rows[] = $row;
            }
        }
        $correct = count(array_filter($rows, fn (IcdRow $r) => $r->assessment === 'Y'));
        $total = count($rows);

        return new self($rows, $total, $correct, $total > 0 ? round($correct / $total * 100, 2) : 0.0);
    }

    /** @param  list<IcdRow>  $rows */
    public static function stored(array $rows, int $totalCodes, int $correctCodes, float $accuracy): self
    {
        return new self($rows, $totalCodes, $correctCodes, $accuracy);
    }
}
