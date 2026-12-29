<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A signed punch with one location reading. The time, the action and whether
 * the place is inside a work site are never taken from here.
 */
class PunchRequest extends CredentialRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // Missing when the phone gave no location.
            'location' => ['nullable', 'array'],
            'location.latitude' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.longitude' => ['required_with:location', 'numeric', 'between:-180,180'],
            'location.accuracy' => ['required_with:location', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array{latitude: float, longitude: float, accuracy: float}|null
     */
    public function reading(): ?array
    {
        return $this->input('location') === null ? null : [
            'latitude' => $this->float('location.latitude'),
            'longitude' => $this->float('location.longitude'),
            'accuracy' => $this->float('location.accuracy'),
        ];
    }
}
