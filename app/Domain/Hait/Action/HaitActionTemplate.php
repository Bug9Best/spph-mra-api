<?php

namespace App\Domain\Hait\Action;

/** A ready-made problem / cause / fix to start a plan from (hait_action_templates). */
final class HaitActionTemplate
{
    public function __construct(
        public int $id,
        public HaitActionSource $source,
        public string $title,
        public string $problem,
        public ?string $cause,
        public string $action,
    ) {}
}
