<?php

namespace ApiMedia\FilamentQuickLogin\Tests\Fixtures;

use Filament\Models\Contracts\HasName;
use Illuminate\Foundation\Auth\User;

final class UserWithFilamentName extends User implements HasName
{
    protected $table = 'workbench_users';

    public function getFilamentName(): string
    {
        return 'Operator '.strstr($this->email, '@', true);
    }
}
