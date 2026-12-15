<?php

namespace App\Domain\Mra;

/** One of the 10 criteria groups on the OPD audit form (audit_opd_topic_master); unlike IPD it takes the master table as is. */
final class OpdTopic implements ScoringTopic
{
    public function __construct(
        public int $id,
        public string $name,
        public int $maxCriteria,
        public bool $canBeNa,
    ) {}
}
