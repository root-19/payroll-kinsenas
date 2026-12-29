<?php

namespace App\Http\Requests\Portal;

use App\Support\EmployeeRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/**
 * What employees may change about themselves. Anything else in the input is
 * dropped, because only these fields are saved.
 */
class PortalProfileRequest extends FormRequest
{
    public const array FIELDS = ['phone', 'email', 'address', 'city', 'province', 'zip_code'];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|mixed|string>>
     */
    public function rules(): array
    {
        return [
            ...Arr::only(EmployeeRules::rules(), self::FIELDS),
            // The same limits as the owner's form.
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
            'remove_photo' => ['boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return EmployeeRules::messages();
    }
}
