<?php

namespace App\Http\Controllers\Portal;

use App\Models\Employee;
use Illuminate\Http\Request;

trait FindsPortalEmployee
{
    /**
     * Get the employee who is signed in. Portal pages take nobody else's
     * record from the address or the input.
     */
    protected function employee(Request $request): Employee
    {
        return $request->user()->employee ?? abort(403);
    }
}
