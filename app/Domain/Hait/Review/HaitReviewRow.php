<?php

namespace App\Domain\Hait\Review;

use App\Domain\Hait\IcdType;

/** One code of a reviewed record as the reviewer sees it (type, the code given, the diagnosis) and the reviewer's own answer. */
final class HaitReviewRow
{
    public function __construct(
        public int $detailId,
        public int $seq,
        public IcdType $type,
        public ?string $docCode,
        public ?string $diagnosisText,
        public ?string $assessment = null,
        public ?string $auditCode = null,
    ) {}
}
