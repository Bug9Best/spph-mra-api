<?php

namespace App\Http\Requests;

use App\Domain\Mra\PsychOpdAudit;
use App\Domain\Mra\PsychRehab;
use App\Domain\Mra\TopicScore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PsychOpdAuditRequest extends FormRequest
{
    public function rules(): array
    {
        $flags = fn (string $prefix, int $columns) => [
            "$prefix.na" => ['boolean'],
            "$prefix.missing" => ['boolean'],
            "$prefix.no_record" => ['boolean'],
            "$prefix.checked" => ['array'],
            "$prefix.checked.*" => ['integer', 'between:1,'.$columns],
            "$prefix.na_columns" => ['array'],
            "$prefix.na_columns.*" => ['integer', 'between:1,'.$columns],
        ];

        return [
            'vn' => ['required', 'string', 'max:20'],
            'hn' => ['required', 'string', 'max:20'],
            'patient_name' => ['required', 'string', 'max:150'],
            'visit_date' => ['required', 'date_format:Y-m-d'],
            // The legacy box took "08:30" and also "0830".
            'visit_time' => ['nullable', 'string', 'regex:/^([01]?\d|2[0-3]):?[0-5]\d$/'],
            'department_id' => ['required', 'integer'],
            'doctor_id' => ['required', 'integer'],
            'auditor_id' => ['required', 'integer'],
            'audit_date' => ['nullable', 'date_format:Y-m-d'],
            'findings' => ['array'],
            'findings.*' => [Rule::in(OpdAuditRequest::FINDINGS)],
            'overall_remark' => ['nullable', 'string', 'max:2000'],
            'scores' => ['array'],
            'scores.*.topic_id' => ['required', 'integer'],
            ...$flags('scores.*', TopicScore::COLUMNS),
            'scores.*.remarks' => ['array'],
            'scores.*.remarks.*' => ['nullable', 'string', 'max:255'],
            'rehab' => ['array'],
            'rehab.*.profession_id' => ['required', 'integer', 'min:1'],
            'rehab.*.auditor_id' => ['nullable', 'integer', 'min:1'],
            'rehab.*.round_no' => ['required', 'integer', 'min:1', 'max:99'],
            ...$flags('rehab.*', PsychRehab::OPD_CRITERIA),
            'rehab.*.remark' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'vn.required' => 'กรุณากรอก VN',
            'hn.required' => 'กรุณากรอก HN',
            'patient_name.required' => 'กรุณากรอกชื่อ-สกุลผู้ป่วย',
            'visit_date.required' => 'กรุณาระบุวันที่รับบริการ',
            'visit_time.regex' => 'รูปแบบเวลาไม่ถูกต้อง (ชั่วโมง:นาที)',
            'department_id.required' => 'กรุณาเลือกคลินิก / แผนก',
            'doctor_id.required' => 'กรุณาเลือกแพทย์ผู้รักษา',
            'auditor_id.required' => 'กรุณาเลือกผู้ตรวจสอบ',
            'rehab.*.profession_id.*' => 'กรุณาเลือกวิชาชีพของรายการ Rehab',
            '*.date_format' => 'รูปแบบวันที่ไม่ถูกต้อง',
        ];
    }

    /** The audit as typed; the use case adds the recorder and the scores' totals. */
    public function toAudit(): PsychOpdAudit
    {
        $v = $this->validated();

        return new PsychOpdAudit(
            id: null,
            vn: trim($v['vn']),
            hn: trim($v['hn']),
            patientName: trim($v['patient_name']),
            visitDate: $v['visit_date'],
            visitTime: self::time($v['visit_time'] ?? null),
            departmentId: (int) $v['department_id'],
            doctorId: (int) $v['doctor_id'],
            auditorId: (int) $v['auditor_id'],
            auditDate: $v['audit_date'] ?? null,
            findings: array_values(array_unique($v['findings'] ?? [])),
            overallRemark: trim((string) ($v['overall_remark'] ?? '')),
            scores: array_map(fn (array $s) => $this->score((int) $s['topic_id'], $s, array_map('strval', array_filter($s['remarks'] ?? [], fn ($r) => $r !== null))), array_values($v['scores'] ?? [])),
            rehab: array_map(fn (array $r) => new PsychRehab(
                (int) $r['profession_id'],
                ($r['auditor_id'] ?? null) ? (int) $r['auditor_id'] : null,
                (int) $r['round_no'],
                $this->score(PsychOpdAudit::REHAB_TOPIC, $r),
                trim((string) ($r['remark'] ?? '')),
                criteria: PsychRehab::OPD_CRITERIA,
            ), array_values($v['rehab'] ?? [])),
        );
    }

    /** "8:30" and "0830" both become "08:30". */
    private static function time(?string $time): ?string
    {
        $digits = preg_replace('/\D/', '', trim((string) $time));
        if ($digits === '') {
            return null;
        }
        $digits = str_pad($digits, 4, '0', STR_PAD_LEFT);

        return substr($digits, 0, 2).':'.substr($digits, 2, 2);
    }

    /** @param  array<string, mixed>  $s  @param  list<string>  $remarks */
    private function score(int $topicId, array $s, array $remarks = []): TopicScore
    {
        return new TopicScore(
            $topicId,
            (bool) ($s['na'] ?? false),
            (bool) ($s['missing'] ?? false),
            (bool) ($s['no_record'] ?? false),
            $s['checked'] ?? [],
            $s['na_columns'] ?? [],
            $remarks,
        );
    }
}
