<?php

namespace App\Domain\Hait;

/**
 * Suggests an assessment for one code, as the legacy hait_icd_hint(): E for an external cause as principal
 * diagnosis, C for the manual's "do not use" codes (rule C1), D for a V-Y code shorter than 5 characters (rule B9)
 * or a code that has sub-codes, F for a code longer than a real one. Procedures are only looked up.
 */
final class IcdHinter
{
    /** ICD-10 codes the manual lists as "ไม่สมควรใช้" (rule C1). */
    private const C1_CODES = ['J069', 'D229', 'L029', 'L039', 'T07', 'T140', 'T141', 'T142', 'T143', 'T144', 'T145', 'T146', 'T147', 'T148', 'T149', 'Z349'];

    public function __construct(private IcdCatalog $catalog) {}

    public function hint(string $code, IcdType $type): IcdHint
    {
        $n = IcdCode::normalize($code);
        if ($n === '') {
            return new IcdHint($n, 'empty');
        }
        if ($type === IcdType::Procedure) {
            $title = $this->catalog->procedure($n);

            return $title !== null
                ? new IcdHint($n, 'ok', null, 'พบรหัสหัตถการในตาราง ICD-9', $title)
                : new IcdHint($n, 'skip', null, 'ไม่ตรวจอัตโนมัติสำหรับรหัสหัตถการ (ตรวจด้วยตนเอง)');
        }
        if (preg_match('/^[A-Z][0-9]{2}[0-9A-Z]{0,3}$/', $n) !== 1) {
            return new IcdHint($n, 'invalid_format', null, 'รูปแบบรหัส ICD-10 ไม่ถูกต้อง');
        }

        $external = in_array($n[0], ['V', 'W', 'X', 'Y'], true);
        $title = $this->catalog->diagnosis($n);
        if ($title !== null) {
            return match (true) {
                $type === IcdType::Principal && $external => new IcdHint($n, 'ok', 'E', 'ใช้รหัสสาเหตุภายนอก (V W X Y) เป็นรหัสโรคหลัก', $title),
                in_array($n, self::C1_CODES, true) => new IcdHint($n, 'ok', 'C', 'รหัสนี้อยู่ในรายการรหัสที่ไม่สมควรใช้ (กฎ C1) น่าจะมาจากคำวินิจฉัยที่ไม่ระบุชนิด/ตำแหน่ง', $title),
                $external && strlen($n) < 5 => new IcdHint($n, 'ok', 'D', 'รหัส V00-Y34 ควรมี 5 ตัวอักษร (กฎ B9)', $title),
                default => new IcdHint($n, 'ok', null, 'พบรหัสในตาราง ICD-10', $title),
            };
        }

        $children = $this->catalog->diagnosesUnder($n, 5);
        if ($children !== []) {
            return new IcdHint($n, 'incomplete', 'D', 'รหัสมีตัวเลขไม่ครบทุกหลัก (มีรหัสย่อย เช่น '.implode(', ', array_slice($children, 0, 3)).')', '', $children);
        }
        for ($length = strlen($n) - 1; $length >= 4; $length--) {
            $prefix = substr($n, 0, $length);
            $title = $this->catalog->diagnosis($prefix);
            if ($title !== null) {
                return new IcdHint($n, 'too_long', 'F', "รหัสมีตัวเลขมากเกินไป (รหัสที่มีอยู่จริงคือ {$prefix})", $title, [$prefix]);
            }
        }

        return new IcdHint($n, 'notfound', null, 'ไม่พบรหัสนี้ในตาราง ICD-10');
    }
}
