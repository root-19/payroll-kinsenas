<?php

namespace App\Http\Requests\Portal;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class AcceptInvitationRequest extends FormRequest
{
    use PasswordValidationRules;

    protected function prepareForValidation(): void
    {
        // Signing in compares lowercase addresses.
        $this->merge(['email' => Str::lower($this->string('email')->trim()->toString())]);
    }

    /**
     * Get the validation rules that apply to the request. Whether the email is
     * taken is checked by the controller, after everything else.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => $this->passwordRules(),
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
            'email.*' => 'Enter a valid email address.',
            'password.required' => 'Choose a password.',
            'password.confirmed' => 'The two passwords are not the same.',
        ];
    }
}
