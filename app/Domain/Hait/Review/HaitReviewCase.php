<?php

namespace App\Domain\Hait\Review;

use App\Domain\Hait\HaitScope;

/**
 * A record drawn for a second, blind ICD review (hait_review_case): who reviews it and whether it is done.
 * The HN / AN and the first auditor are for admins only; the review form never shows the first auditor's results.
 */
final class HaitReviewCase
{
    public function __construct(
        public int $id,
        public int $icdHeadId,
        public ?int $roundId,
        public ?string $roundName,
        public HaitScope $scope,
        public int $reviewerId,
        public ?string $reviewerName,
        public string $status,
        public ?string $assignedAt,
        public ?string $reviewedAt,
        public int $codes,
        public string $hn,
        public ?string $vn,
        public ?string $an,
        public ?string $visitDate,
        public int $firstAuditorId,
        public ?string $firstAuditorName,
    ) {}

    public function isDone(): bool
    {
        return $this->status === 'done';
    }
}
