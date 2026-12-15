<?php

namespace App\Domain\Hait\Report;

/**
 * The reads of the older OPD pages: the dashboard (report/hait_dashboard.php, hait_opd_dashboard.php) and the
 * code-by-code ICD tables (hait_opd_summary.php, hait_icd_summary.php). Dates are visit dates, inclusive.
 */
interface HaitOpdReportRepository
{
    /**
     * The OPD A1 records: how many, their mean %, and how many fall in each grade (80 / 70 / 60).
     *
     * @return array{n: int, mean: float|null, a: int, b: int, c: int, d: int}
     */
    public function recordGrades(string $start, string $end): array;

    /**
     * Per A1 topic: the raw points, the detail rows and how many of them are NA.
     *
     * @return list<array{topic_id: int, raw: float, rows: int, na: int}>
     */
    public function topicTotals(string $start, string $end): array;

    /**
     * The non-NA A1 remarks (a JSON list or comma-separated text), with their topic.
     *
     * @return list<array{topic_id: int, remark: string}>
     */
    public function remarks(string $start, string $end): array;

    /**
     * Every OPD ICD code in the period, by visit date and time (the A1 visit's), HN and entry order.
     *
     * @return list<array{hn: string, visit_date: string, visit_time: string|null, code_type: string, doc_code: string|null, audit_code: string|null, assessment_code: string|null, remark: string|null}>
     */
    public function codeSheet(string $start, string $end): array;

    /**
     * One page of the OPD ICD codes, the newest visit first, by HN / VN / name and result.
     *
     * @return array{total: int, rows: list<array{visit_date: string, hn: string, vn: string|null, pt_name: string|null, auditor: string|null, code_type: string, doc_code: string|null, audit_code: string|null, assessment_code: string|null, remark: string|null}>}
     */
    public function codePage(string $start, string $end, ?string $search, ?string $result, int $page, ?int $perPage): array;
}
