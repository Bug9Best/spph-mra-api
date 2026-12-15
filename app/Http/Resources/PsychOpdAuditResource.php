<?php

namespace App\Http\Resources;

use App\Domain\Mra\AuditLogEntry;
use App\Domain\Mra\OpdTopic;
use App\Domain\Mra\PsychOpdAudit;
use App\Domain\Mra\ScoreSheet;
use App\Domain\Mra\TopicScore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PsychOpdAudit */
class PsychOpdAuditResource extends JsonResource
{
    /**
     * @param  list<OpdTopic>  $topics
     * @param  list<AuditLogEntry>  $history
     */
    public function __construct(PsychOpdAudit $audit, private array $topics, private array $history = [])
    {
        parent::__construct($audit);
    }

    public function toArray(Request $request): array
    {
        $max = ScoreSheet::maxCriteria($this->topics);
        $names = $this->names;

        return [
            'id' => $this->id,
            'vn' => $this->vn,
            'hn' => $this->hn,
            'patient_name' => $this->patientName,
            'visit_date' => $this->visitDate,
            'visit_time' => $this->visitTime,
            'department_id' => $this->departmentId,
            'doctor_id' => $this->doctorId,
            'auditor_id' => $this->auditorId,
            'audit_date' => $this->auditDate,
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
            'doctor_name' => $names?->doctor,
            'auditor_name' => $names?->auditor,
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
