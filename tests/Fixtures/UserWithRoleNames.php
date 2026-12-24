<?php

namespace ApiMedia\FilamentQuickLogin\Tests\Fixtures;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection;

final class UserWithRoleNames extends User
{
    protected $table = 'workbench_users';

    protected $casts = ['demo_roles' => 'array'];

    public function getRoleNames(): Collection
    {
        return collect($this->demo_roles ?? []);
    }
}
