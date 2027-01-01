<?php

namespace App\Http\Requests\BankRecon;

use App\Http\Requests\Company\CompanyRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class StatementUploadRequest extends CompanyRequest
{
    /**
     * Kept at the default upload limit of PHP.
     */
    public const int MAX_KILOBYTES = 2048;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Left empty, the name comes from the account number in the file.
            'account_label' => ['nullable', 'string', 'max:100'],
            'file' => [
                'required', 'file', 'extensions:xlsx,csv,pdf', 'max:'.self::MAX_KILOBYTES,
                // What the file is, not what its name says. The controller also
                // checks that the contents go with the extension.
                'mimetypes:application/pdf,text/plain,text/csv,application/csv,application/zip,application/octet-stream,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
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
            'account_label.max' => 'Use 100 characters or fewer.',
            'file.required' => 'Choose the statement file.',
            'file.uploaded' => 'The file did not upload. Use a file of 2 MB or less.',
            'file.extensions' => 'Use a CSV, Excel (.xlsx) or PDF file. Open an old .xls file in Excel and save it as .xlsx first.',
            'file.mimetypes' => 'Use a CSV, Excel (.xlsx) or PDF file.',
            'file.max' => 'Use a file of 2 MB or less.',
        ];
    }
}
