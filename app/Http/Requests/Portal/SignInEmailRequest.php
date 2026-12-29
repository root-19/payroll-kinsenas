<?php

namespace App\Http\Requests\Portal;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class SignInEmailRequest extends FormRequest
{
    use PasswordValidationRules;

    protected function prepareForValidation(): void
    {
        // Signing in compares lowercase addresses.
        $this->merge(['login_email' => Str::lower($this->string('login_email')->trim()->toString())]);
    }

    /**
     * Get the validation rules that apply to the request. Whether the email is
     * taken is checked by the controller, after the password.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'login_email' => ['required', 'string', 'email', 'max:255'],
            'current_password' => $this->currentPasswordRules(),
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
            'login_email.*' => 'Enter a valid email address.',
            'current_password.required' => 'Enter your current password.',
        ];
    }
}
