<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** @property list<string>|null $demo_roles */
final class User extends Authenticatable implements FilamentUser
{
    protected $table = 'workbench_users';

    protected $fillable = ['name', 'email', 'password', 'can_access_panel', 'demo_roles'];

    protected $casts = ['demo_roles' => 'array'];

    /** @return BelongsToMany<Organization, $this> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'workbench_memberships');
    }

    public function currentOrganization(): ?Organization
    {
        $organizations = $this->organizations()->limit(2)->useWritePdo()->get();

        return $organizations->count() === 1 ? $organizations->first() : null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->getAttribute('can_access_panel');
    }
}
