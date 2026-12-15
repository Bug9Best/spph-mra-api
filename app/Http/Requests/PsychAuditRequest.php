<?php

namespace App\Http\Requests;

use App\Domain\Mra\PsychAudit;
use App\Domain\Mra\PsychRehab;
use App\Domain\Mra\TopicScore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PsychAuditRequest extends FormRequest
{
    public function rules(): array
    {
        $flags = fn (string $prefix) => [
            "$prefix.na" => ['boolean'],
            "$prefix.missing" => ['boolean'],
            "$prefix.no_record" => ['boolean'],
            "$prefix.checked" => ['array'],
            "$prefix.checked.*" => ['integer', 'between:1,'.TopicScore::COLUMNS],
            "$prefix.na_columns" => ['array'],
            "$prefix.na_columns.*" => ['integer', 'between:1,'.TopicScore::COLUMNS],
        ];

        return [
            'an' => ['required', 'string', 'max:20'],
            'hn' => ['nullable', 'string', 'max:20'],
            'patient_name' => ['required', 'string', 'max:150'],
            'department_id' => ['required', 'integer'],
            'ward_id' => ['required', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'doc_auditor_id' => ['nullable', 'integer'],
            'profession_id' => ['required', 'integer'],
            'co_auditor_id' => ['nullable', 'integer'],
            'admit_date' => ['nullable', 'date_format:Y-m-d'],
            'discharge_date' => ['required', 'date_format:Y-m-d'],
            'audit_date' => ['nullable', 'date_format:Y-m-d'],
            'alive' => ['boolean'],
            'findings' => ['array'],
            'findings.*' => [Rule::in(IpdAuditRequest::FINDINGS)],
            'review_result' => ['required', Rule::in(['no_issue', 'has_issue'])],
            'issues' => ['array'],
            'issues.*' => ['nullable', 'string', 'max:500'],
            'scores' => ['array'],
            'scores.*.topic_id' => ['required', 'integer'],
            ...$flags('scores.*'),
            'scores.*.remarks' => ['array'],
            'scores.*.remarks.*' => ['nullable', 'string', 'max:255'],
            'rehab' => ['array'],
            'rehab.*.profession_id' => ['required', 'integer', 'min:1'],
            'rehab.*.auditor_id' => ['required', 'integer', 'min:1'],
            'rehab.*.round_no' => ['required', 'integer', 'min:1', 'max:99'],
            ...$flags('rehab.*'),
            'rehab.*.remark' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'an.required' => 'กรุณากรอก AN',
            'patient_name.required' => 'กรุณากรอกชื่อ-สกุลผู้ป่วย',
            'discharge_date.required' => 'กรุณากรอก D/C Date',
            'department_id.required' => 'กรุณาเลือกแผนก',
            'ward_id.required' => 'กรุณาเลือกหอผู้ป่วย',
            'profession_id.required' => 'กรุณาเลือกวิชาชีพ',
            'rehab.*.profession_id.*' => 'กรุณาเลือกสหวิชาชีพของรายการ Rehab',
            'rehab.*.auditor_id.*' => 'กรุณาเลือกผู้ตรวจของรายการ Rehab',
            '*.date_format' => 'รูปแบบวันที่ไม่ถูกต้อง',
        ];
    }

    /** The audit as typed; the use case adds the recorder and the scores' totals. */
    public function toAudit(): PsychAudit
    {
        $v = $this->validated();
        $issues = array_values(array_filter(array_map('trim', array_map('strval', $v['issues'] ?? [])), fn (string $i) => $i !== ''));
        $id = fn (string $key) => ($v[$key] ?? 0) > 0 ? (int) $v[$key] : null;

        return new PsychAudit(
            id: null,
            an: trim($v['an']),
            hn: ($hn = trim((string) ($v['hn'] ?? ''))) === '' ? null : $hn,
            patientName: trim($v['patient_name']),
            departmentId: (int) $v['department_id'],
            wardId: (int) $v['ward_id'],
            doctorId: $id('doctor_id'),
            docAuditorId: $id('doc_auditor_id'),
            professionId: (int) $v['profession_id'],
            coAuditorId: $id('co_auditor_id'),
            admitDate: $v['admit_date'] ?? null,
            dischargeDate: $v['discharge_date'],
            auditDate: $v['audit_date'] ?? null,
            alive: (bool) ($v['alive'] ?? false),
            findings: [...array_values(array_unique($v['findings'] ?? [])), 'result_'.$v['review_result']],
            overallRemark: $v['review_result'] === 'has_issue' ? implode("\n", $issues) : '',
            scores: array_map(fn (array $s) => $this->score((int) $s['topic_id'], $s, array_map('strval', array_filter($s['remarks'] ?? [], fn ($r) => $r !== null))), array_values($v['scores'] ?? [])),
            rehab: array_map(fn (array $r) => new PsychRehab(
                (int) $r['profession_id'],
                (int) $r['auditor_id'],
                (int) $r['round_no'],
                $this->score(PsychAudit::REHAB_TOPIC, $r),
                trim((string) ($r['remark'] ?? '')),
            ), array_values($v['rehab'] ?? [])),
        );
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
