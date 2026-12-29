<?php

namespace App\Support\Reports;

interface Report
{
    public function title(): string;

    /**
     * @return non-empty-list<ReportView> The first one opens by default
     */
    public function views(): array;

    public function table(ReportQuery $query): ReportTable;
}
