<?php

namespace App\Support\Reports;

/**
 * One column of a report. The type decides how a value is shown on screen, in
 * Excel and in the PDF.
 */
final readonly class ReportColumn
{
    /**
     * @param  'text'|'date'|'count'|'days'|'minutes'|'money'|'private'  $type  Money is in centavos; private is a government number
     * @param  bool  $total  Add the column up in the last row
     * @param  float  $width  Share of the page in the PDF
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $type = 'text',
        public bool $total = false,
        public float $width = 1,
    ) {}

    public function isNumeric(): bool
    {
        return in_array($this->type, ['count', 'days', 'minutes', 'money'], true);
    }

    /**
     * @return array{key: string, label: string, type: string}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'type' => $this->type];
    }
}
