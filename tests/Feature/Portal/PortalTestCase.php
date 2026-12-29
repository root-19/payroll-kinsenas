<?php

namespace Tests\Feature\Portal;

use App\Models\Employee;
use App\Models\User;
use App\Support\Portal\PortalAccess;
use Tests\Feature\Leave\LeaveTestCase;

abstract class PortalTestCase extends LeaveTestCase
{
    /**
     * Make a portal login the way an employee does. Signs nobody in.
     */
    protected function login(Employee $employee, string $email = 'ana@example.com'): User
    {
        $login = PortalAccess::accept($this->token($employee), $email, 'password');
        $this->assertNotNull($login);

        return User::query()->findOrFail($login->id);
    }

    protected function token(Employee $employee): string
    {
        return basename((string) PortalAccess::invite($employee, $this->user));
    }

    /**
     * Sign in as an employee. Their record is loaded again on each request, as
     * in real use.
     */
    protected function signIn(User $login): static
    {
        return $this->actingAs(User::query()->findOrFail($login->id));
    }
}
