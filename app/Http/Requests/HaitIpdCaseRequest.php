<?php

namespace App\Http\Requests;

use App\Domain\Hait\HaitIpdCase;
use App\Domain\Hait\HaitTopicScore;
use App\Domain\Hait\IcdRow;
use App\Domain\Hait\IcdType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A HAIT IPD case: the shared header, and `a3` and / or `icd` when that form is being saved. */
class HaitIpdCaseRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'an' => ['required', 'string', 'max:20'],
            'hn' => ['required', 'string', 'max:20'],
            'patient_name' => ['required', 'string', 'max:255'],
            'admit_date' => ['nullable', 'date_format:Y-m-d'],
            'discharge_date' => ['required', 'date_format:Y-m-d'],
            'audit_date' => ['nullable', 'date_format:Y-m-d'],
            'auditor_id' => ['required', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', Rule::exists('master_departments', 'id')],
            'ward_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'coder_id' => ['nullable', 'integer'],
            'round_id' => ['nullable', 'integer'],
            'a3' => ['nullable', 'array'],
            'a3.scores' => ['nullable', 'array'],
            'a3.scores.*.topic_id' => ['required', 'integer'],
            'a3.scores.*.score' => ['nullable', 'integer', 'between:0,99'],
            'a3.scores.*.na' => ['boolean'],
            'a3.scores.*.remarks' => ['array'],
            'a3.scores.*.remarks.*' => ['nullable', 'string', 'max:255'],
            'icd' => ['nullable', 'array'],
            'icd.rows' => ['nullable', 'array'],
            'icd.rows.*.type' => ['required', Rule::enum(IcdType::class)],
            'icd.rows.*.doc_code' => ['nullable', 'string', 'max:30'],
            'icd.rows.*.audit_code' => ['nullable', 'string', 'max:30'],
            'icd.rows.*.diagnosis' => ['nullable', 'string', 'max:255'],
            'icd.rows.*.assessment' => ['nullable', 'string', 'size:1'],
            'icd.rows.*.reason' => ['nullable', 'string', 'max:30'],
            'icd.rows.*.remark' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'an.required' => 'กรุณากรอก AN',
            'hn.required' => 'กรุณากรอก HN',
            'patient_name.required' => 'กรุณากรอกชื่อ-สกุลผู้ป่วย',
            'discharge_date.required' => 'กรุณาระบุวันที่จำหน่าย',
            'auditor_id.required' => 'กรุณาเลือกผู้ตรวจสอบ',
            'department_id.exists' => 'ไม่พบแผนก/คลินิกที่เลือก',
            '*.date_format' => 'รูปแบบวันที่ไม่ถูกต้อง',
        ];
    }

    public function toCase(): HaitIpdCase
    {
        $v = $this->validated();
        $int = fn (mixed $value) => $value === null || (int) $value === 0 ? null : (int) $value;

        return new HaitIpdCase(
            id: null,
            an: trim($v['an']),
            hn: trim($v['hn']),
            patientName: trim($v['patient_name']),
            admitDate: $v['admit_date'] ?? null,
            dischargeDate: $v['discharge_date'],
            auditDate: $v['audit_date'] ?? null,
            auditorId: (int) $v['auditor_id'],
            departmentId: $int($v['department_id'] ?? null),
            wardId: $int($v['ward_id'] ?? null),
            doctorId: $int($v['doctor_id'] ?? null),
            coderId: $int($v['coder_id'] ?? null),
            roundId: $int($v['round_id'] ?? null),
        );
    }

    /** @return list<HaitTopicScore>|null */
    public function a3Scores(): ?array
    {
        $a3 = $this->validated()['a3'] ?? null;
        if ($a3 === null) {
            return null;
        }

        return array_map(fn (array $s) => new HaitTopicScore(
            (int) $s['topic_id'],
            isset($s['score']) ? (int) $s['score'] : null,
            (bool) ($s['na'] ?? false),
            array_values(array_unique(array_filter(array_map(fn ($r) => trim((string) $r), $s['remarks'] ?? []), fn (string $r) => $r !== ''))),
        ), array_values($a3['scores'] ?? []));
    }

    /** @return list<IcdRow>|null */
    public function icdRows(): ?array
    {
        $icd = $this->validated()['icd'] ?? null;
        if ($icd === null) {
            return null;
        }
        $text = fn (mixed $s) => ($s = trim((string) $s)) === '' ? null : $s;

        return array_map(fn (array $r) => new IcdRow(
            IcdType::from($r['type']),
            $text($r['doc_code'] ?? null),
            $text($r['audit_code'] ?? null),
            ($a = strtoupper(trim((string) ($r['assessment'] ?? '')))) === '' ? null : $a,
            $text($r['diagnosis'] ?? null),
            $text($r['reason'] ?? null),
            $text($r['remark'] ?? null),
        ), array_values($icd['rows'] ?? []));
    }
}
