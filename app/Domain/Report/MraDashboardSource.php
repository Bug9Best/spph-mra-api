<?php

namespace App\Domain\Report;

/** The rows the MRA home dashboard is worked out from: every scored MRA audit, whatever its date. */
interface MraDashboardSource
{
    /** MRA IPD audits, dated by discharge, with their ward and overall findings. @return list<DashboardCase> */
    public function ipdCases(): array;

    /** MRA OPD audits, dated by visit. @return list<DashboardCase> */
    public function opdCases(): array;

    /** The topic rows of the MRA IPD audits. @return list<ReportDetail> */
    public function ipdDetails(): array;

    /** @return list<ReportTopic> */
    public function ipdTopics(): array;
}
