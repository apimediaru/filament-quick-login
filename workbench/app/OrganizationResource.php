<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

final class OrganizationResource extends Resource
{
    protected static ?string $model = Organization::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $recordTitleAttribute = 'name';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return FilteredDashboard::getUrl();
    }
}
