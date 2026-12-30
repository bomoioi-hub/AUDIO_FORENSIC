<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasPublicId, Notifiable;

    protected $fillable = ['uuid', 'name', 'email', 'password', 'position', 'institution_id', 'is_active', 'is_demo', 'signature_path'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    private ?Collection $permissionNames = null;

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'is_demo' => 'boolean', 'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function hasRole(string ...$names): bool
    {
        return $this->roles->whereIn('name', $names)->isNotEmpty();
    }

    public function hasPermission(string $name): bool
    {
        if ($this->hasRole('super_admin')) {
            return true;
        }
        $this->permissionNames ??= Permission::whereIn('id', fn ($q) => $q->select('permission_id')->from('role_permissions')->whereIn('role_id', $this->roles->pluck('id')))->pluck('name');

        return $this->permissionNames->contains($name);
    }

    public function isStaff(): bool
    {
        return $this->roles->where('name', '!=', 'applicant')->isNotEmpty();
    }

    public function scopeWithPermission($q, string $name)
    {
        return $q->where('is_active', true)->whereHas('roles', fn ($r) => $r->where('name', 'super_admin')->orWhereHas('permissions', fn ($p) => $p->where('name', $name)));
    }

    public function scopeWithRole($q, string $role)
    {
        return $q->where('is_active', true)->whereHas('roles', fn ($r) => $r->where('name', $role));
    }
}
