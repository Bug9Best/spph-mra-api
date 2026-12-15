<?php

namespace App\Http\Resources;

use App\Domain\Mra\AuditLogEntry;
use App\Domain\Mra\IpdTopic;
use App\Domain\Mra\PsychAudit;
use App\Domain\Mra\ScoreSheet;
use App\Domain\Mra\TopicScore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PsychAudit */
class PsychAuditResource extends JsonResource
{
    /**
     * @param  list<IpdTopic>  $topics
     * @param  list<AuditLogEntry>  $history
     */
    public function __construct(PsychAudit $audit, private array $topics, private array $history = [])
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
            'doc_auditor_id' => $this->docAuditorId,
            'profession_id' => $this->professionId,
            'co_auditor_id' => $this->coAuditorId,
            'admit_date' => $this->admitDate,
            'discharge_date' => $this->dischargeDate,
            'audit_date' => $this->auditDate,
            'alive' => $this->alive,
            'findings' => $this->findings,
            'overall_remark' => $this->overallRemark,
            'total_score' => $this->totalScore,
            'total_full_score' => $this->totalFullScore,
            'total_percent' => $this->totalPercent,
            'rehab_average' => $this->rehabAverage(),
            'recorder_id' => $this->recorderId,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'department_name' => $names?->department,
            'ward_name' => $names?->ward,
            'doctor_name' => $names?->doctor,
            'doc_auditor_name' => $names?->docAuditor,
            'profession_name' => $names?->profession,
            'co_auditor_name' => $names?->coAuditor,
            'recorder_name' => $names?->recorder,
            'updater_name' => $names?->updater,
            'scores' => array_map(function (TopicScore $s) use ($max, $request) {
                $criteria = $max[$s->topicId] ?? TopicScore::COLUMNS;
                $row = new TopicScoreResource($s, $max)->toArray($request);

                return [...$row, 'raw_score' => $this->resource->rawScore($s, $criteria)];
            }, $this->scores),
            'rehab' => PsychRehabResource::collection($this->rehab),
            'history' => AuditLogEntryResource::collection($this->history),
        ];
    }
}
