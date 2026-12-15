<?php

namespace App\Domain\Hait\Rw;

/** The hospital's own reference of average RW by principal diagnosis (hait_rw_ref) and the payment per RW. */
interface HaitRwRepository
{
    public function count(): int;

    /** @return list<array{icd10: string, avg_rw: float, note: ?string}> the first codes */
    public function sample(int $limit): array;

    /** Adds or replaces the codes. @param  list<array{icd10: string, avg_rw: float, note: ?string}>  $rows */
    public function upsert(array $rows): void;

    public function clear(): int;

    /** Baht per RW (hait_settings rw_base_rate, 8,350 by default). */
    public function rate(): float;

    public function saveRate(float $rate, int $userId): void;

    /**
     * The audited IPD principal diagnoses judged wrong in the period, with the RW of the original and of the audited code
     * (null when the code is not in the reference).
     *
     * @return list<array{an: ?string, hn: string, visit_date: string, doc_code: ?string, audit_code: ?string, assessment: string, rw_doc: ?float, rw_audit: ?float}>
     */
    public function wrongPrincipals(string $start, string $end): array;
}
