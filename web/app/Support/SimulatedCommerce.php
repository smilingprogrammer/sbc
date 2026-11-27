<?php

namespace App\Support;

final class SimulatedCommerce
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            || (app()->environment('staging') && config('commerce.simulation_enabled') === true);
    }
}
