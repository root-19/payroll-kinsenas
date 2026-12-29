<?php

namespace App\Http\Requests\Company;

use App\Models\Position;
use Illuminate\Contracts\Validation\ValidationRule;

class PositionRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Position|null $position */
        $position = $this->route('position');

        return [
            'title' => [
                'required', 'string', 'max:100',
                $this->uniqueInCompany('positions', 'title', 'position')
                    ->where('department_id', $this->integer('department_id')),
            ],
            'department_id' => ['required', 'integer', $this->activeInCompany('departments', $position?->department_id)],
            'salary_grade_id' => ['nullable', 'integer', $this->activeInCompany('salary_grades', $position?->salary_grade_id)],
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
            'title.required' => 'Enter a position title.',
            'title.unique' => 'This department already has a position with this title.',
            'department_id.required' => 'Choose a department.',
            'department_id.exists' => 'Choose a department from the list.',
            'salary_grade_id.exists' => 'Choose a salary grade from the list.',
        ];
    }
}
