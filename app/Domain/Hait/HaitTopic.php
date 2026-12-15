<?php

namespace App\Domain\Hait;

/** One topic of a HAIT record-quality form (hait_topic_master): its score range, whether NA is allowed, and its rubric. */
final class HaitTopic
{
    /** @param  array<int, string>  $rubric  score => what earns it */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public int $minScore,
        public int $maxScore,
        public bool $canBeNa,
        public array $rubric = [],
    ) {}
}
