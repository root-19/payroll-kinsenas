<?php

namespace App\Http\Requests\BankRecon;

use App\Http\Requests\Company\CompanyRequest;
use App\Support\BankRecon\StatementFile;
use App\Support\BankRecon\StatementMapping;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StatementMappingRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $column = ['nullable', 'integer', 'min:0', 'max:'.(StatementFile::MAX_COLUMNS - 1)];

        return [
            'header_row' => ['required', 'integer', 'min:1', 'max:'.StatementMapping::HEADER_ROWS],
            'date_order' => ['required', Rule::in(['mdy', 'dmy'])],
            'columns' => ['required', 'array'],
            'columns.date' => ['required', 'integer', 'min:0', 'max:'.(StatementFile::MAX_COLUMNS - 1)],
            'columns.reference' => $column,
            'columns.description' => $column,
            'columns.counterparty' => $column,
            'columns.indicator' => $column,
            'columns.debit' => $column,
            'columns.credit' => $column,
            'columns.amount' => $column,
            'columns.balance' => $column,
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $columns = $this->array('columns');
            $hasAmount = ($columns['amount'] ?? null) !== null;
            $hasSides = ($columns['debit'] ?? null) !== null || ($columns['credit'] ?? null) !== null;

            if ($hasAmount === $hasSides) {
                $validator->errors()->add('columns.amount', $hasAmount
                    ? 'Choose either one amount column, or the debit and credit columns.'
                    : 'Choose the debit and credit columns, or the one amount column.');
            }

            if (($columns['indicator'] ?? null) !== null && ! $hasAmount) {
                $validator->errors()->add('columns.indicator', 'The credit or debit column goes with the one amount column. Choose that one too.');
            }
        }];
    }

    public function mapping(): StatementMapping
    {
        $columns = [];

        foreach (StatementMapping::FIELDS as $field) {
            $value = $this->validated("columns.{$field}");
            $columns[$field] = $value === null ? null : (int) $value;
        }

        return new StatementMapping($this->integer('header_row'), $this->string('date_order')->toString(), $columns);
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'header_row.*' => 'Choose the row that holds the column names.',
            'date_order.*' => 'Choose how the dates are written.',
            'columns.date.required' => 'Choose the date column.',
            'columns.*.*' => 'Choose a column from the list.',
        ];
    }
}
