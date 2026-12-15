<?php

namespace App\Http\Requests;

use App\Domain\Hait\HaitIcdAudit;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\IcdRow;
use App\Domain\Hait\IcdType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A standalone ICD audit: scope OPD (A2, with a VN) or IPD (A4, with an AN and a ward), its header and its rows. */
class HaitIcdAuditRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::enum(HaitScope::class)],
            'hn' => ['required', 'string', 'max:20'],
            'vn' => ['nullable', 'string', 'max:20'],
            'an' => ['nullable', 'string', 'max:20'],
            'patient_name' => ['required', 'string', 'max:255'],
            'visit_date' => ['required', 'date_format:Y-m-d'],
            'auditor_id' => ['required', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', Rule::exists('master_departments', 'id')],
            'ward_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'coder_id' => ['nullable', 'integer'],
            'round_id' => ['nullable', 'integer'],
            'rows' => ['present', 'array'],
            'rows.*.type' => ['required', Rule::enum(IcdType::class)],
            'rows.*.doc_code' => ['nullable', 'string', 'max:30'],
            'rows.*.audit_code' => ['nullable', 'string', 'max:30'],
            'rows.*.diagnosis' => ['nullable', 'string', 'max:255'],
            'rows.*.assessment' => ['nullable', 'string', 'size:1'],
            'rows.*.reason' => ['nullable', 'string', 'max:30'],
            'rows.*.remark' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'scope.*' => 'ประเภทต้องเป็น OPD หรือ IPD',
            'hn.required' => 'กรุณากรอก HN',
            'patient_name.required' => 'กรุณากรอกชื่อ-สกุลผู้ป่วย',
            'visit_date.required' => 'กรุณาระบุวันที่',
            'auditor_id.required' => 'กรุณาเลือกผู้ตรวจสอบ',
            'department_id.exists' => 'ไม่พบแผนก/คลินิกที่เลือก',
            '*.date_format' => 'รูปแบบวันที่ไม่ถูกต้อง',
        ];
    }

    public function toAudit(): HaitIcdAudit
    {
        $v = $this->validated();
        $text = fn (mixed $s) => ($s = trim((string) $s)) === '' ? null : $s;
        $int = fn (mixed $value) => $value === null || (int) $value === 0 ? null : (int) $value;

        return new HaitIcdAudit(
            id: null,
            scope: HaitScope::from($v['scope']),
            hn: trim($v['hn']),
            vn: $text($v['vn'] ?? null),
            an: $text($v['an'] ?? null),
            patientName: trim($v['patient_name']),
            visitDate: $v['visit_date'],
            auditorId: (int) $v['auditor_id'],
            departmentId: $int($v['department_id'] ?? null),
            doctorId: $int($v['doctor_id'] ?? null),
            coderId: $int($v['coder_id'] ?? null),
            wardId: $int($v['ward_id'] ?? null),
            roundId: $int($v['round_id'] ?? null),
        );
    }

    /** @return list<IcdRow> */
    public function rows(): array
    {
        $text = fn (mixed $s) => ($s = trim((string) $s)) === '' ? null : $s;

        return array_map(fn (array $r) => new IcdRow(
            IcdType::from($r['type']),
            $text($r['doc_code'] ?? null),
            $text($r['audit_code'] ?? null),
            ($a = strtoupper(trim((string) ($r['assessment'] ?? '')))) === '' ? null : $a,
            $text($r['diagnosis'] ?? null),
            $text($r['reason'] ?? null),
            $text($r['remark'] ?? null),
        ), array_values($this->validated()['rows']));
    }
}
