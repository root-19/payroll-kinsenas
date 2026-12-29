<?php

namespace App\Http\Requests\Company;

use App\Enums\OutsideRule;
use App\Support\TimeClock\OfficeNetwork;
use App\Support\TimeClock\TimeClock;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TimeClockRequest extends CompanyRequest
{
    /**
     * There is nothing to save to until the latest migration has been run.
     */
    protected function prepareForValidation(): void
    {
        abort_unless(TimeClock::isReady(), 404);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_enabled' => ['required', 'boolean'],
            'outside_rule' => ['required', Rule::enum(OutsideRule::class)],
            'sites' => ['present', 'array', 'list', 'max:50'],
            'sites.*' => ['array'],
            'sites.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('work_sites', 'id')->where('company_id', $this->company()->id)],
            'sites.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'sites.*.latitude' => ['bail', 'required', 'numeric', 'between:-90,90'],
            'sites.*.longitude' => ['bail', 'required', 'numeric', 'between:-180,180'],
            'sites.*.radius_m' => ['required', 'integer', 'between:30,5000'],
            'networks' => ['present', 'array', 'list', 'max:20'],
            'networks.*' => ['bail', 'required', 'string', 'max:50', 'distinct:ignore_case', function (string $attribute, string $value, Closure $fail): void {
                $error = OfficeNetwork::error($value);

                if ($error !== null) {
                    $fail($error);
                }
            }],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->boolean('is_enabled') && $this->input('sites') === [] && $this->input('networks') === []) {
                $validator->errors()->add('sites', __('Add a work site or an office network, so that there is something to check against.'));
            }
        }];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sites.max' => __('Save at most 50 work sites.'),
            'sites.*.id.*' => __('This work site no longer exists. Reload the page.'),
            'sites.*.name.required' => __('Enter a name.'),
            'sites.*.name.distinct' => __('Two work sites have this name.'),
            'sites.*.latitude.*' => __('Choose the place on the map.'),
            'sites.*.longitude.*' => __('Choose the place on the map.'),
            'sites.*.radius_m.*' => __('Enter 30 to 5,000 metres.'),
            'networks.max' => __('Save at most 20 networks.'),
            'networks.*.required' => __('Enter an IP address, or remove this line.'),
            'networks.*.distinct' => __('This network is listed twice.'),
        ];
    }
}
