<?php

namespace App\Support;

use App\Models\User;

class AccountDestination
{
    public static function for(User $user, string $workspace): string
    {
        if (! $user->hasVerifiedEmail()) {
            return route($workspace.'.verification.notice');
        }
        if ($workspace === 'buyer' && ! $user->buyer_onboarded_at) {
            $profile = $user->buyerProfile()->first();
            if (! $profile) {
                return route('buyer.onboarding.profile');
            }
            if (! $profile->location_step_completed_at) {
                return route('buyer.onboarding.location');
            }

            return route('buyer.onboarding.welcome');
        }

        return route($workspace.'.home');
    }
}
