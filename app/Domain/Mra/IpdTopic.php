<?php

namespace App\Domain\Mra;

/** One of the 12 criteria groups on the IPD audit form (audit_topic_master). */
final class IpdTopic implements ScoringTopic
{
    /** Topics that may be marked "not applicable" as a whole, whatever the master table says. */
    private const NA_TOPICS = [7, 8, 9, 10, 11];

    public function __construct(
        public int $id,
        public string $name,
        public int $maxCriteria,
        public bool $canBeNa,
    ) {}

    /**
     * Builds a topic with the legacy form's hard-coded rules: topic 2 (Discharge summary: Other) has 7 criteria,
     * every other topic 9, and topics 7-11 can be marked NA.
     */
    public static function fromMaster(int $id, string $name, bool $canBeNa): self
    {
        return new self($id, $name, $id === 2 ? 7 : 9, $canBeNa || in_array($id, self::NA_TOPICS, true));
    }
}
