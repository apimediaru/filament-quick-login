<?php

namespace ApiMedia\FilamentQuickLogin\Tests\Fixtures;

use Filament\Models\Contracts\HasName;
use Illuminate\Foundation\Auth\User;

final class UserWithoutEmail extends User implements HasName
{
    protected $table = 'users_without_email';

    public function getFilamentName(): string
    {
        return trim($this->getAttribute('first_name').' '.$this->getAttribute('last_name'));
    }
}
