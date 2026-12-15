<?php

namespace App\Domain\Mra;

/**
 * What the form warns about while a case is typed: the same AN / VN already recorded in this system,
 * the HN audited before, and other names stored for the HN in any system.
 */
final class DuplicateReport
{
    /** @param  list<string>  $otherNames */
    public function __construct(
        public int $encounters = 0,
        public int $repeatHn = 0,
        public array $otherNames = [],
    ) {}
}
