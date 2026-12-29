<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\Leave\LeaveRequestRequest;
use App\Models\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Leave filed in the portal: the owner's rules, always for the employee who
 * is signed in.
 */
class PortalLeaveRequest extends LeaveRequestRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return Arr::except(parent::rules(), 'employee_id');
    }

    public function employee(): Employee
    {
        return $this->user()->employee ?? abort(403);
    }
}
