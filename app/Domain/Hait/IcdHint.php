<?php

namespace App\Domain\Hait;

/**
 * What the code tables say about one code: ok | incomplete | too_long | notfound | invalid_format | empty | skip,
 * and the assessment letter they suggest (only a suggestion: the auditor decides).
 */
final class IcdHint
{
    /** @param  list<string>  $suggest */
    public function __construct(
        public string $code,
        public string $status,
        public ?string $hint = null,
        public string $message = '',
        public string $description = '',
        public array $suggest = [],
    ) {}
}
