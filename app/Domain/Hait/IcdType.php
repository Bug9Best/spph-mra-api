<?php

namespace App\Domain\Hait;

/**
 * The code types of the ICD audit forms (manual pp.10-11 / 20-21): 1 principal diagnosis, 2 comorbidity,
 * 3 complication, 4 other diagnosis, 5 external cause, P procedure. OPD (A2) uses 1, 4, 5 and P.
 */
enum IcdType: string
{
    case Principal = '1';
    case Comorbidity = '2';
    case Complication = '3';
    case Other = '4';
    case External = '5';
    case Procedure = 'P';

    private const LABELS = [
        'Y' => 'Y: ถูกต้อง',
        'A' => 'A: รหัสผิดพลาด',
        'B' => 'B: มีรหัสแต่ไม่มีคำวินิจฉัย/หัตถการในบันทึก',
        'C' => 'C: รหัสด้อยคุณภาพ (คำวินิจฉัยไม่บอกชนิด/ตำแหน่ง)',
        'D' => 'D: ตัวเลขไม่ครบทุกหลัก',
        'E' => 'E: ใช้รหัสสาเหตุภายนอก (V W X Y) เป็นโรคหลัก',
        'F' => 'F: ตัวเลขมากเกินไป',
        'G' => 'G: ควรมีรหัสนี้ แต่ไม่ปรากฏ',
        'H' => 'H: ไม่ควรมีรหัสนี้ แต่มี',
    ];

    /** @return list<self> */
    public static function forScope(HaitScope $scope): array
    {
        return $scope === HaitScope::Ipd
            ? self::cases()
            : [self::Principal, self::Other, self::External, self::Procedure];
    }

    /** The assessment letters this type allows, with their labels. @return array<string, string> */
    public function assessments(): array
    {
        $letters = match ($this) {
            self::Principal => ['Y', 'A', 'B', 'C', 'D', 'E', 'F'],
            self::Procedure => ['Y', 'A', 'B', 'D', 'F', 'G', 'H'],
            default => ['Y', 'A', 'B', 'C', 'D', 'F', 'G', 'H'],
        };
        $labels = array_intersect_key(self::LABELS, array_flip($letters));
        if ($this === self::Procedure) {
            $labels['B'] = 'B: มีรหัสหัตถการแต่ไม่มีการทำหัตถการในบันทึก';
        }

        return $labels;
    }

    /** audit_hait_icd_detail.code_type, which the legacy reports still read. */
    public function legacyCodeType(): string
    {
        return match ($this) {
            self::Principal => 'PDX',
            self::Procedure => 'PROC',
            default => 'SDX',
        };
    }

    /** Rows saved before icd_type existed carry only the legacy code type. */
    public static function fromLegacy(?string $icdType, string $codeType): self
    {
        return self::tryFrom((string) $icdType) ?? match ($codeType) {
            'PDX' => self::Principal,
            'PROC' => self::Procedure,
            default => self::Other,
        };
    }
}
