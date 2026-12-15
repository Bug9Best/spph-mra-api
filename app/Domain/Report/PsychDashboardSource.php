<?php

namespace App\Domain\Report;

/** The rows the Psych dashboard is worked out from: every Psych audit, as the legacy dashboard read them all. */
interface PsychDashboardSource
{
    /** Psych IPD audits, dated by discharge, with their ward. @return list<PsychCase> */
    public function ipdCases(): array;

    /** Psych OPD audits, dated by visit. @return list<PsychCase> */
    public function opdCases(): array;

    /** The topic rows of every Psych IPD audit. @return list<ReportDetail> */
    public function ipdDetails(): array;

    /** The Psych IPD topics (they share audit_topic_master with MRA IPD). @return list<ReportTopic> */
    public function ipdTopics(): array;
}
