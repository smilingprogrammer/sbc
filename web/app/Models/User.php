<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\DirectOrderUpdated;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    public function unreadDirectOrderUpdates(): MorphMany
    {
        return $this->unreadNotifications()->where('type', DirectOrderUpdated::class);
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    public function supplier(): HasOne
    {
        return $this->hasOne(Supplier::class, 'owner_id', 'supplier_owner_key');
    }

    public function getSupplierOwnerKeyAttribute(): int
    {
        return $this->team_owner_id ?? $this->id;
    }

    public function supplierOwnerId(): int
    {
        return $this->supplier_owner_key;
    }

    public function hasRole(Role $role): bool
    {
        return ! $this->access_disabled_at && $this->roleAssignments()->where('role', $role->value)->exists();
    }

    public function canOperate(string $area): bool
    {
        if ($this->hasRole(Role::AccessAdministrator)) {
            return true;
        }
        $roles = match ($area) {
            'procurement' => [Role::ProcurementSpecialist],
            'logistics', 'support' => [Role::LogisticsCoordinator],
            'finance' => [Role::FinanceInitiator, Role::FinanceApprover],
            'finance_initiate' => [Role::FinanceInitiator],
            'finance_approve' => [Role::FinanceApprover],
            default => [],
        };
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    public function buyerProfile(): HasOne
    {
        return $this->hasOne(BuyerProfile::class);
    }

    public function canEnterWorkspace(string $workspace): bool
    {
        $roles = array_map(fn ($role) => $role->value,
            array_filter(Role::cases(), fn ($role) => $role->workspace() === $workspace));

        return ! $this->access_disabled_at && $this->roleAssignments()->whereIn('role', $roles)->exists();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'buyer_onboarded_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
