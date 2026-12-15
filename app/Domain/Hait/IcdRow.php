<?php

namespace App\Domain\Hait;

/** One code on an ICD audit form: the coder's code, the auditor's code, the assessment letter and why. */
final class IcdRow
{
    public function __construct(
        public IcdType $type,
        public ?string $docCode,
        public ?string $auditCode,
        public ?string $assessment,
        public ?string $diagnosis = null,
        public ?string $reason = null,
        public ?string $remark = null,
        public ?string $hint = null,
        public int $seq = 0,
    ) {}

    public function isBlank(): bool
    {
        return ($this->docCode ?? '') === '' && ($this->auditCode ?? '') === '' && ($this->diagnosis ?? '') === '' && ($this->remark ?? '') === '';
    }
}
