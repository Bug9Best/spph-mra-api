<?php

namespace App\Domain\Hait;

/** hait_settings: the module switch and the targets the forms and reports use. */
interface HaitSettings
{
    /** Whether everyone may use HAIT; when off only admins can (the legacy hait_guard_*). */
    public function enabled(): bool;

    /** The A1 / A3 pass mark in percent (a1_pass_pct, 80 by default). */
    public function passPercent(): float;

    /** The hospital's target for correct ICD codes in percent (icd_accuracy_target, 90 by default); a policy, not a ministry criterion. */
    public function icdTarget(): float;

    /** The fewest records a round samples (sample_min_n, 40 by default). */
    public function sampleMinimum(): int;

    /** The two sample percentages a round may use: the standard one and the one for a high volume (5 and 3 by default). @return array{0: float, 1: float} */
    public function samplePercents(): array;

    /** The share of a round's ICD audits drawn for a second review, in percent (review_pct, 10 by default). */
    public function reviewPercent(): float;

    /** The stored text of a setting, or null when it was never saved. */
    public function raw(string $key): ?string;

    /** Saves a setting (insert or update) with who changed it. */
    public function set(string $key, string $value, ?int $userId): void;
}
