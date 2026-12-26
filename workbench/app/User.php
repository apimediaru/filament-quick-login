<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;

/** @property list<string>|null $demo_roles */
class User extends Authenticatable implements FilamentUser, HasTenants
{
    protected $table = 'workbench_users';

    protected $fillable = ['name', 'email', 'password', 'can_access_panel', 'demo_roles', 'username', 'phone'];

    protected $casts = ['demo_roles' => 'array'];

    /** @return BelongsToMany<Organization, $this> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'workbench_memberships', 'user_id')->withPivot('roles');
    }

    public function currentOrganization(): ?Organization
    {
        $organizations = $this->organizations()->limit(2)->useWritePdo()->get();

        return $organizations->count() === 1 ? $organizations->first() : null;
    }

    /** @return list<Organization>|Collection<int, Organization> */
    public function getTenants(Panel $panel): array|Collection
    {
        return $this->organizations()->wherePivot('listed', true)->useWritePdo()->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $this->organizations()->whereKey($tenant->getKey())->wherePivot('allowed', true)->useWritePdo()->exists();
    }

    /** @return list<string> */
    public function labelsFor(Organization $company): array
    {
        return json_decode($company->pivot?->getAttribute('roles') ?? '[]', true, flags: JSON_THROW_ON_ERROR);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->getAttribute('can_access_panel');
    }
}
