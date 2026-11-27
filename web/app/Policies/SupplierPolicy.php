<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasVerifiedEmail() && $user->hasRole(Role::SupplierReviewer);
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $this->viewAny($user) || ($user->hasRole(Role::Supplier) && $supplier->owner_id === $user->id);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->hasVerifiedEmail() && $user->hasRole(Role::Supplier) && $supplier->owner_id === $user->id && $supplier->isEditable();
    }

    public function review(User $user, Supplier $supplier): bool
    {
        return $this->viewAny($user) && ! $supplier->is_demo && $supplier->owner_id !== $user->id;
    }
}
