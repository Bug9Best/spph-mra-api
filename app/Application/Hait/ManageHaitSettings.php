<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitSettings;
use Illuminate\Validation\ValidationException;

/** The admin page admin/hait_settings.php: the module switch, the sampling rules and the hospital's targets. */
final class ManageHaitSettings
{
    /** key => [label, hint, min, max], in the legacy order. */
    public const FIELDS = [
        'sample_pct_default' => ['สัดส่วนสุ่มมาตรฐาน (%)', 'คู่มือ: 5% ของผู้รับบริการในช่วงเวลา', 1, 100],
        'sample_pct_high_volume' => ['สัดส่วนสุ่มเมื่อปริมาณมาก (%)', 'คู่มือ: ลดเป็น 3% ได้ถ้าผู้ป่วยมาก', 1, 100],
        'sample_min_n' => ['จำนวนตัวอย่างขั้นต่ำต่อรอบ (ราย)', 'คู่มือ: ไม่ต่ำกว่า 40 รายการต่อการตรวจแต่ละครั้ง', 1, 100000],
        'a1_pass_pct' => ['เป้าหมายคะแนนคุณภาพการบันทึก (%)', 'นโยบายของโรงพยาบาล — คู่มือไม่ได้กำหนดเกณฑ์ผ่าน', 1, 100],
        'icd_accuracy_target' => ['เป้าหมายความแม่นยำการให้รหัส ICD (%)', 'นโยบายของโรงพยาบาล — คู่มือไม่ได้กำหนดเกณฑ์ผ่าน', 1, 100],
    ];

    public function __construct(private HaitSettings $settings) {}

    /** @return array{enabled: bool, fields: list<array{key: string, label: string, hint: string, min: int, max: int, value: string}>} */
    public function show(): array
    {
        $fields = [];
        foreach (self::FIELDS as $key => [$label, $hint, $min, $max]) {
            $fields[] = ['key' => $key, 'label' => $label, 'hint' => $hint, 'min' => $min, 'max' => $max, 'value' => $this->settings->raw($key) ?? ''];
        }

        return ['enabled' => $this->settings->enabled(), 'fields' => $fields];
    }

    /**
     * Saves every field or none, as the legacy form (it stopped at the first bad value; this checks all first).
     *
     * @param  array<string, mixed>  $values
     */
    public function save(bool $enabled, array $values, ?int $userId): void
    {
        $clean = [];
        $errors = [];
        foreach (self::FIELDS as $key => [$label, , $min, $max]) {
            $v = trim((string) ($values[$key] ?? ''));
            if (! is_numeric($v) || $v < $min || $v > $max) {
                $errors[$key] = "ค่า \"$label\" ต้องเป็นตัวเลขระหว่าง $min ถึง $max";

                continue;
            }
            $clean[$key] = (string) (0 + $v);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $this->settings->set('hait_enabled', $enabled ? '1' : '0', $userId);
        foreach ($clean as $key => $v) {
            $this->settings->set($key, $v, $userId);
        }
    }
}
