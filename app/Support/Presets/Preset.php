<?php

namespace App\Support\Presets;

/**
 * A suggested record. It is only a suggestion: nothing is stored until the user
 * reviews and saves it.
 */
final readonly class Preset
{
    /**
     * @param  string  $key  Stays the same when the user renames the record
     * @param  array<string, mixed>  $values  Input for the form request of the record
     * @param  string|null  $hint  Shown under the row
     */
    public function __construct(
        public string $key,
        public array $values,
        public ?string $hint = null,
        public bool $selected = true,
    ) {}
}
