<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Filament\Auth\Pages\Login;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use SensitiveParameter;

final class UsernameLogin extends Login
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')->label('Username')->required()->autocomplete('username')->autofocus();
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return ['username' => $data['email'], 'password' => $data['password']];
    }
}
