<?php

namespace App\Http\Requests\BankRecon;

use App\Enums\BankTransactionStatus;
use App\Http\Requests\Company\CompanyRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A click on a status or a change of the remarks. Each is sent on its own.
 */
class TransactionUpdateRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', Rule::enum(BankTransactionStatus::class)],
            'remarks' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.*' => 'Choose Open, Used or Done.',
            'remarks.max' => 'Use 500 characters or fewer.',
        ];
    }
}
