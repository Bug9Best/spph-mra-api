<?php

namespace App\Http\Requests;

use App\Domain\Mra\OpdAudit;
use App\Domain\Mra\TopicScore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpdAuditRequest extends FormRequest
{
    /** The overall-findings boxes the OPD form offers. */
    public const FINDINGS = ['handwriting', 'no_time', 'no_signature', 'no_icd10'];

    public function rules(): array
    {
        return [
            'vn' => ['required', 'string', 'max:20'],
            'hn' => ['required', 'string', 'max:20'],
            'patient_name' => ['required', 'string', 'max:150'],
            'visit_date' => ['required', 'date_format:Y-m-d'],
            'visit_time' => ['nullable', 'string', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'department_id' => ['required', 'integer'],
            'doctor_id' => ['required', 'integer'],
            'auditor_id' => ['required', 'integer'],
            'audit_date' => ['nullable', 'date_format:Y-m-d'],
            'findings' => ['array'],
            'findings.*' => [Rule::in(self::FINDINGS)],
            'overall_remark' => ['nullable', 'string', 'max:2000'],
            'scores' => ['array'],
            'scores.*.topic_id' => ['required', 'integer'],
            'scores.*.na' => ['boolean'],
            'scores.*.missing' => ['boolean'],
            'scores.*.no_record' => ['boolean'],
            'scores.*.checked' => ['array'],
            'scores.*.checked.*' => ['integer', 'between:1,'.TopicScore::COLUMNS],
            'scores.*.na_columns' => ['array'],
            'scores.*.na_columns.*' => ['integer', 'between:1,'.TopicScore::COLUMNS],
            'scores.*.remarks' => ['array'],
            'scores.*.remarks.*' => ['nullable', 'string', 'max:255'],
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
            'doctor_id.required' => 'กรุณาเลือกแพทย์ผู้ตรวจ',
            'auditor_id.required' => 'กรุณาเลือกผู้ตรวจสอบ',
            '*.date_format' => 'รูปแบบวันที่ไม่ถูกต้อง',
        ];
    }

    /** The audit as typed; the use case adds the recorder and the scores' totals. */
    public function toAudit(): OpdAudit
    {
        $v = $this->validated();
        $time = trim((string) ($v['visit_time'] ?? ''));

        return new OpdAudit(
            id: null,
            vn: trim($v['vn']),
            hn: trim($v['hn']),
            patientName: trim($v['patient_name']),
            visitDate: $v['visit_date'],
            visitTime: $time === '' ? null : str_pad($time, 5, '0', STR_PAD_LEFT),
            departmentId: (int) $v['department_id'],
            doctorId: (int) $v['doctor_id'],
            auditorId: (int) $v['auditor_id'],
            auditDate: $v['audit_date'] ?? null,
            findings: array_values(array_unique($v['findings'] ?? [])),
            overallRemark: trim((string) ($v['overall_remark'] ?? '')),
            scores: array_map(fn (array $s) => new TopicScore(
                (int) $s['topic_id'],
                (bool) ($s['na'] ?? false),
                (bool) ($s['missing'] ?? false),
                (bool) ($s['no_record'] ?? false),
                $s['checked'] ?? [],
                $s['na_columns'] ?? [],
                array_map('strval', array_filter($s['remarks'] ?? [], fn ($r) => $r !== null)),
            ), array_values($v['scores'] ?? [])),
        );
    }
}
