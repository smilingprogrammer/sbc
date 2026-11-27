<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasVerifiedEmail() && $user->hasRole(Role::SupplierReviewer);
    }

    public function own(User $user, Product $product): bool
    {
        return $user->hasVerifiedEmail() && $user->hasRole(Role::Supplier) && $product->supplier->owner_id === $user->supplierOwnerId() && ! $product->is_demo;
    }

    public function view(User $user, Product $product): bool
    {
        return $this->own($user, $product) || $this->viewAny($user);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->own($user, $product) && in_array($product->status, ['draft', 'needs_information', 'paused'], true) && ! in_array($product->supplier->status, ['rejected', 'suspended'], true);
    }

    public function review(User $user, Product $product): bool
    {
        return $this->viewAny($user) && $product->supplier->owner_id !== $user->id && ! $product->is_demo;
    }
}
