<?php

namespace ApiMedia\FilamentQuickLogin\Tests\Fixtures;

use Filament\Auth\MultiFactor\Email\Concerns\InteractsWithEmailAuthentication;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Illuminate\Foundation\Auth\User;
use Illuminate\Notifications\Notifiable;

final class UserWithEmailAuthentication extends User implements HasEmailAuthentication
{
    use InteractsWithEmailAuthentication;
    use Notifiable;

    protected $table = 'workbench_users';

    public function hasEmailAuthentication(): bool
    {
        return true;
    }
}
