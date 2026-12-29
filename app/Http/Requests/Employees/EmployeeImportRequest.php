<?php

namespace App\Http\Requests\Employees;

use App\Http\Requests\Company\CompanyRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class EmployeeImportRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'extensions:xlsx,csv', 'max:1024']];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Choose a file to upload.',
            'file.uploaded' => 'The file did not upload. Use a file of 1 MB or less.',
            'file.extensions' => 'Use an Excel (.xlsx) or CSV file.',
            'file.max' => 'Use a file of 1 MB or less.',
        ];
    }
}
