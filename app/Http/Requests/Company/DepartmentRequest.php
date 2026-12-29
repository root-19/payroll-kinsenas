<?php

namespace App\Http\Requests\Company;

use Illuminate\Contracts\Validation\ValidationRule;

class DepartmentRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueInCompany('departments', 'name', 'department')],
            'code' => ['nullable', 'string', 'max:20', $this->uniqueInCompany('departments', 'code', 'department')],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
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
            'name.required' => 'Enter a department name.',
            'name.unique' => 'You already have a department with this name.',
            'code.unique' => 'Another department uses this code.',
        ];
    }
}
