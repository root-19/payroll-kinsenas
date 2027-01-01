<?php

namespace App\Http\Requests\BankRecon;

use App\Enums\BankTransactionStatus;
use App\Http\Requests\Company\CompanyRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A picture for a bank line, with or without marking the line in the same step.
 */
class ReceiptRequest extends CompanyRequest
{
    public const int MAX_KILOBYTES = 5120;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => [
                'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.self::MAX_KILOBYTES, 'dimensions:max_width=8000,max_height=12000',
            ],
            'status' => ['nullable', Rule::in([BankTransactionStatus::Used->value, BankTransactionStatus::Done->value])],
            'remarks' => ['nullable', 'string', 'max:500'],
            // Set to attach a picture that is already on another line.
            'anyway' => ['boolean'],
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
            'image.required' => 'Choose a picture.',
            'image.uploaded' => 'The picture did not upload. Use one of 5 MB or less.',
            'image.max' => 'Use a picture of 5 MB or less.',
            'image.*' => 'Use a PNG, JPG or WEBP picture.',
            'status.*' => 'Choose Used or Done.',
            'remarks.max' => 'Use 500 characters or fewer.',
        ];
    }
}
