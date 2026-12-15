<?php

namespace App\Domain\Hait;

/** The score an auditor gave one topic: a number in the topic's range, or NA; plus the problems noted. */
final class HaitTopicScore
{
    /** @param  list<string>  $remarks */
    public function __construct(
        public int $topicId,
        public ?int $score,
        public bool $na = false,
        public array $remarks = [],
    ) {}
}
