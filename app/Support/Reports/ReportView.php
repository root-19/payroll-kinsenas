<?php

namespace App\Support\Reports;

/**
 * One way to look at a report, with the controls it needs.
 */
final readonly class ReportView
{
    /**
     * @param  'none'|'range'|'month'|'year'  $period
     * @param  list<'search'|'department'|'status'|'leave_type'|'run'>  $filters
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $period,
        public array $filters,
    ) {}

    /**
     * Get the label for use inside a sentence. SSS and PhilHealth keep their
     * capitals.
     */
    public function inSentence(): string
    {
        return preg_match('/^.+\p{Lu}/u', $this->label) === 1 ? $this->label : mb_strtolower($this->label);
    }
}
