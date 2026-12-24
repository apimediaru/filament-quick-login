<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

class FilteredDashboard extends Dashboard
{
    use HasFiltersForm;

    public ?string $draft = null;

    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')->options(['open' => 'Open', 'closed' => 'Closed']),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFiltersFormContentComponent(),
            TextInput::make('draft')->label('Unsaved note')->live(),
        ]);
    }
}
