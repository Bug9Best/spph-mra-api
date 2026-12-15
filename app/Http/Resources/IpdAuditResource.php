<?php

namespace App\Http\Resources;

use App\Domain\Mra\AuditLogEntry;
use App\Domain\Mra\IpdAudit;
use App\Domain\Mra\IpdTopic;
use App\Domain\Mra\ScoreSheet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IpdAudit */
class IpdAuditResource extends JsonResource
{
    /**
     * @param  list<IpdTopic>  $topics
     * @param  list<AuditLogEntry>  $history
     */
    public function __construct(IpdAudit $audit, private array $topics, private array $history = [])
    {
        parent::__construct($audit);
    }

    public function toArray(Request $request): array
    {
        $max = ScoreSheet::maxCriteria($this->topics);
        $names = $this->names;

        return [
            'id' => $this->id,
            'an' => $this->an,
            'hn' => $this->hn,
            'patient_name' => $this->patientName,
            'department_id' => $this->departmentId,
            'ward_id' => $this->wardId,
            'doctor_id' => $this->doctorId,
            'auditor_id' => $this->auditorId,
            'admit_date' => $this->admitDate,
            'discharge_date' => $this->dischargeDate,
            'audit_date' => $this->auditDate,
            'findings' => $this->findings,
            'other_text' => $this->otherText,
            'overall_remark' => $this->overallRemark,
            'total_score' => $this->totalScore,
            'total_full_score' => $this->totalFullScore,
            'total_percent' => $this->totalPercent,
            'recorder_id' => $this->recorderId,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'department_name' => $names?->department,
            'ward_name' => $names?->ward,
            'doctor_name' => $names?->doctor,
            'auditor_name' => $names?->auditor,
            'recorder_name' => $names?->recorder,
            'updater_name' => $names?->updater,
            'scores' => array_map(fn ($s) => new TopicScoreResource($s, $max), $this->scores),
            'history' => AuditLogEntryResource::collection($this->history),
        ];
    }
}
