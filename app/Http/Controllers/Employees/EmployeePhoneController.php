<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\TimeClock\ClockPhones;
use App\Support\TimeClock\TimeClock;
use Illuminate\Http\RedirectResponse;

/**
 * Lets the owner take away the phone an employee times in with.
 */
class EmployeePhoneController extends Controller
{
    use ShowsToasts;

    public function destroy(Employee $employee): RedirectResponse
    {
        abort_unless(TimeClock::isReady(), 404);

        return ClockPhones::remove($employee)
            ? $this->backWithToast(__('Phone removed. The employee can register another one.'))
            : $this->backWithToast(__('This employee has no registered phone.'), 'info');
    }
}
