<?php

namespace App\Http\Requests;

use App\Domain\Hait\HaitOpdVisit;
use App\Domain\Hait\HaitTopicScore;
use App\Domain\Hait\IcdRow;
use App\Domain\Hait\IcdType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A HAIT OPD visit: the shared header, and `a1` and / or `icd` when that form is being saved. */
class HaitOpdVisitRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'hn' => ['required', 'string', 'max:20'],
            'vn' => ['nullable', 'string', 'max:20'],
            'patient_name' => ['required', 'string', 'max:255'],
            'visit_date' => ['required', 'date_format:Y-m-d'],
            'visit_time' => ['nullable', 'date_format:H:i'],
            'auditor_id' => ['required', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', Rule::exists('master_departments', 'id')],
            'doctor_id' => ['nullable', 'integer'],
            'coder_id' => ['nullable', 'integer'],
            'round_id' => ['nullable', 'integer'],
            'audit_date' => ['nullable', 'date_format:Y-m-d'],
            'audit_time' => ['nullable', 'date_format:H:i'],
            'a1' => ['nullable', 'array'],
            'a1.scores' => ['nullable', 'array'],
            'a1.scores.*.topic_id' => ['required', 'integer'],
            'a1.scores.*.score' => ['nullable', 'integer', 'between:0,99'],
            'a1.scores.*.na' => ['boolean'],
            'a1.scores.*.remarks' => ['array'],
            'a1.scores.*.remarks.*' => ['nullable', 'string', 'max:500'],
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
            'hn.required' => 'กรุณากรอก HN',
            'patient_name.required' => 'กรุณากรอกชื่อ-สกุลผู้ป่วย',
            'visit_date.required' => 'กรุณาระบุวันที่รับบริการ',
            'auditor_id.required' => 'กรุณาเลือกผู้ตรวจสอบ',
            'department_id.exists' => 'ไม่พบแผนก/คลินิกที่เลือก',
            '*.date_format' => 'รูปแบบวันที่หรือเวลาไม่ถูกต้อง',
        ];
    }

    public function toVisit(): HaitOpdVisit
    {
        $v = $this->validated();
        $text = fn (?string $s) => ($s = trim((string) $s)) === '' ? null : $s;
        $int = fn (mixed $value) => $value === null || (int) $value === 0 ? null : (int) $value;

        return new HaitOpdVisit(
            id: null,
            hn: trim($v['hn']),
            vn: $text($v['vn'] ?? null),
            patientName: trim($v['patient_name']),
            visitDate: $v['visit_date'],
            visitTime: $v['visit_time'] ?? null,
            auditorId: (int) $v['auditor_id'],
            departmentId: $int($v['department_id'] ?? null),
            doctorId: $int($v['doctor_id'] ?? null),
            coderId: $int($v['coder_id'] ?? null),
            roundId: $int($v['round_id'] ?? null),
            auditDate: $v['audit_date'] ?? null,
            auditTime: $v['audit_time'] ?? null,
        );
    }

    /** @return list<HaitTopicScore>|null */
    public function a1Scores(): ?array
    {
        $a1 = $this->validated()['a1'] ?? null;
        if ($a1 === null) {
            return null;
        }

        return array_map(fn (array $s) => new HaitTopicScore(
            (int) $s['topic_id'],
            isset($s['score']) ? (int) $s['score'] : null,
            (bool) ($s['na'] ?? false),
            array_values(array_unique(array_filter(array_map(fn ($r) => trim((string) $r), $s['remarks'] ?? []), fn (string $r) => $r !== ''))),
        ), array_values($a1['scores'] ?? []));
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
