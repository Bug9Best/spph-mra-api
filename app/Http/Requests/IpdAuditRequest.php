<?php

namespace App\Http\Requests;

use App\Domain\Mra\IpdAudit;
use App\Domain\Mra\TopicScore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IpdAuditRequest extends FormRequest
{
    /** The overall-findings boxes the form offers; the review result is added as result_<value>. */
    public const FINDINGS = ['sort_error', 'no_identifier'];

    public function rules(): array
    {
        return [
            'an' => ['required', 'string', 'max:15'],
            'hn' => ['nullable', 'string', 'max:15'],
            'patient_name' => ['required', 'string', 'max:150'],
            'department_id' => ['required', 'integer'],
            'ward_id' => ['required', 'integer'],
            'doctor_id' => ['required', 'integer'],
            'auditor_id' => ['required', 'integer'],
            'admit_date' => ['nullable', 'date_format:Y-m-d'],
            'discharge_date' => ['required', 'date_format:Y-m-d'],
            'audit_date' => ['nullable', 'date_format:Y-m-d'],
            'findings' => ['array'],
            'findings.*' => [Rule::in(self::FINDINGS)],
            'review_result' => ['required', Rule::in(['no_issue', 'has_issue'])],
            'issues' => ['array'],
            'issues.*' => ['nullable', 'string', 'max:500'],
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
            'an.required' => 'กรุณากรอก AN',
            'patient_name.required' => 'กรุณากรอกชื่อ-สกุลผู้ป่วย',
            'discharge_date.required' => 'กรุณาระบุวันจำหน่าย (D/C Date)',
            'department_id.required' => 'กรุณาเลือกแผนก',
            'ward_id.required' => 'กรุณาเลือกหอผู้ป่วย',
            'doctor_id.required' => 'กรุณาเลือกแพทย์ผู้รักษา',
            'auditor_id.required' => 'กรุณาเลือกผู้ตรวจสอบ',
            '*.date_format' => 'รูปแบบวันที่ไม่ถูกต้อง',
        ];
    }

    /** The audit as typed; the use case adds the recorder and the scores' totals. */
    public function toAudit(): IpdAudit
    {
        $v = $this->validated();
        $hasIssue = $v['review_result'] === 'has_issue';
        $issues = array_values(array_filter(array_map('trim', array_map('strval', $v['issues'] ?? [])), fn (string $i) => $i !== ''));

        return new IpdAudit(
            id: null,
            an: trim($v['an']),
            hn: ($hn = trim((string) ($v['hn'] ?? ''))) === '' ? null : $hn,
            patientName: trim($v['patient_name']),
            departmentId: (int) $v['department_id'],
            wardId: (int) $v['ward_id'],
            doctorId: (int) $v['doctor_id'],
            auditorId: (int) $v['auditor_id'],
            admitDate: $v['admit_date'] ?? null,
            dischargeDate: $v['discharge_date'],
            auditDate: $v['audit_date'] ?? null,
            findings: [...array_values(array_unique($v['findings'] ?? [])), 'result_'.$v['review_result']],
            otherText: '',
            overallRemark: $hasIssue ? implode("\n", $issues) : '',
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
