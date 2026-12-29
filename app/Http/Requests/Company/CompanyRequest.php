<?php

namespace App\Http\Requests\Company;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Base for forms that save a record of the signed-in user's company. The
 * EnsureCompanyOwner middleware has already checked that there is one.
 */
abstract class CompanyRequest extends FormRequest
{
    public function company(): Company
    {
        return $this->user()->company ?? abort(403);
    }

    /**
     * Unique within the company, ignoring the record being edited.
     */
    protected function uniqueInCompany(string $table, string $column, ?string $routeParameter = null): Unique
    {
        $rule = Rule::unique($table, $column)->where('company_id', $this->company()->id);
        $record = $routeParameter === null ? null : $this->route($routeParameter);

        return $record === null ? $rule : $rule->ignore($record);
    }

    /**
     * A record of the company that is active, or already chosen before.
     */
    protected function activeInCompany(string $table, ?int $currentId = null): Exists
    {
        return Rule::exists($table, 'id')
            ->where('company_id', $this->company()->id)
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $currentId));
    }

    /**
     * Accept amounts typed with thousands separators, such as 25,000.00.
     */
    protected function stripThousandsSeparators(string ...$fields): void
    {
        foreach ($fields as $field) {
            $value = $this->input($field);

            if (is_string($value) && preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', trim($value)) === 1) {
                $this->merge([$field => str_replace(',', '', trim($value))]);
            }
        }
    }
}
