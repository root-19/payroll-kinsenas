<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\BusinessType;
use App\Models\Company;
use App\Support\Audit\Audit;
use App\Support\Presets\Preset;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Presets are suggested rows that the user reviews, edits and saves. They go
 * through the same form request as records typed by hand.
 */
trait SavesPresets
{
    protected function businessType(Company $company): BusinessType
    {
        return $company->business_type ?? BusinessType::Other;
    }

    /**
     * Get the presets the company does not have yet, for the review on the page.
     *
     * @template TModel of Model
     *
     * @param  list<Preset>  $presets
     * @param  HasMany<TModel, Company>  $records
     * @param  Closure(array<string, mixed>): list<string>  $identity  What makes two records the same
     * @return list<array{key: string, values: array<string, mixed>, hint: string|null, selected: bool}>
     */
    protected function missingPresets(array $presets, HasMany $records, Closure $identity): array
    {
        $held = $this->heldIdentities($records, $identity);

        return array_map(
            fn (Preset $preset) => [
                'key' => $preset->key,
                'values' => $preset->values,
                'hint' => $preset->hint,
                'selected' => $preset->selected,
            ],
            array_values(array_filter(
                $presets,
                fn (Preset $preset) => ! $this->isHeld($preset, $preset->values, $held, $identity),
            )),
        );
    }

    /**
     * Save the reviewed rows, all or none. Rows the company already has are
     * skipped, so sending the same review twice adds nothing.
     *
     * @template TModel of Model
     *
     * @param  list<Preset>  $presets
     * @param  Closure(Company): HasMany<TModel, Company>  $records
     * @param  class-string<FormRequest>  $formRequest
     * @param  Closure(array<string, mixed>): list<string>  $identity
     * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $prepare  Changes a row before it is checked
     * @return int The number of records added
     */
    protected function savePresets(
        Request $request,
        array $presets,
        Closure $records,
        string $formRequest,
        Closure $identity,
        ?Closure $prepare = null,
    ): int {
        $presets = array_column($presets, null, 'key');

        $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*' => ['array'],
            'rows.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys($presets))],
        ], [
            'rows.required' => 'Select at least one row to save.',
            'rows.*.key.*' => 'This suggestion is no longer available. Reload the page and try again.',
        ]);

        return DB::transaction(function () use ($request, $presets, $records, $formRequest, $identity, $prepare): int {
            // Two saves at the same time would both see an empty list.
            $company = Company::query()->lockForUpdate()->findOrFail($request->user()->company_id);
            $held = $this->heldIdentities($records($company), $identity);
            $errors = [];
            $added = 0;

            foreach (array_values($request->array('rows')) as $index => $row) {
                $preset = $presets[$row['key']];
                $input = [...$preset->values, ...Arr::only($row, array_keys($preset->values))];

                if ($this->isHeld($preset, $input, $held, $identity)) {
                    continue;
                }

                try {
                    $input = $prepare === null ? $input : $prepare($input);
                    $record = $records($company)->make($this->validatePreset($request, $formRequest, $input));
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        $errors["rows.{$index}.{$field}"] = $messages;
                    }

                    continue;
                }

                $this->rememberPreset($record, $preset->key);
                Audit::quietly(fn () => $record->save());
                $added++;
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if ($added > 0) {
                $name = mb_strtolower(Str::headline(class_basename($records($company)->getModel())));
                Audit::record(AuditModule::Company, AuditAction::Added, 'Added '.Audit::count($added, $name).' from the suggestions.');
            }

            return $added;
        });
    }

    /**
     * Run a row through the form request that checks records typed by hand.
     *
     * @param  class-string<FormRequest>  $formRequest
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function validatePreset(Request $request, string $formRequest, array $input): array
    {
        $form = $formRequest::create($request->url(), 'POST', $input);
        $form->setContainer(app())->setRedirector(app(Redirector::class));
        $form->setUserResolver($request->getUserResolver());
        // No route, so the rules treat the row as a new record.
        $form->setRouteResolver(fn () => null);
        $form->validateResolved();

        return $form->validated();
    }

    /**
     * Note which preset a record came from. The column is missing until the
     * latest migration has been run; matching by name still works without it.
     */
    protected function rememberPreset(Model $record, string $key): void
    {
        if (Schema::hasColumn($record->getTable(), 'preset_key')) {
            $record->setAttribute('preset_key', $key);
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  HasMany<TModel, Company>  $records
     * @param  Closure(array<string, mixed>): list<string>  $identity
     * @return array<string, true>
     */
    private function heldIdentities(HasMany $records, Closure $identity): array
    {
        $held = [];

        foreach ($records->get() as $record) {
            $values = $record->attributesToArray();

            foreach ($identity($values) as $name) {
                $held[mb_strtolower($name)] = true;
            }

            if (($values['preset_key'] ?? null) !== null) {
                $held["key:{$values['preset_key']}"] = true;
            }
        }

        return $held;
    }

    /**
     * A row counts as held when its preset was saved before, or when an
     * untouched suggestion matches a record. An edited row that clashes with a
     * record gets a validation error instead.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, true>  $held
     * @param  Closure(array<string, mixed>): list<string>  $identity
     */
    private function isHeld(Preset $preset, array $input, array $held, Closure $identity): bool
    {
        if (isset($held["key:{$preset->key}"])) {
            return true;
        }

        $names = $identity($preset->values);

        // Compare field by field first: the input may hold anything.
        foreach ($preset->values as $field => $value) {
            if (is_array($input[$field] ?? null) !== is_array($value)) {
                return false;
            }
        }

        if ($identity($input) !== $names) {
            return false;
        }

        foreach ($names as $name) {
            if (isset($held[mb_strtolower($name)])) {
                return true;
            }
        }

        return false;
    }
}
