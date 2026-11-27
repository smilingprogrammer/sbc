<?php

namespace App\Support;

use Illuminate\Http\Request;

class Portal
{
    public static function current(Request $request): string
    {
        foreach (['buyer', 'supplier', 'admin'] as $portal) {
            if (config("portals.$portal.domain") === $request->getHost()) {
                return $portal;
            }
        }
        $workspace = $request->route('workspace') ?? $request->segment(1);

        return in_array($workspace, ['buyer', 'supplier', 'admin'], true) ? $workspace : 'buyer';
    }

    public static function home(string $portal): string
    {
        return route($portal === 'buyer' ? 'catalog' : $portal.'.home');
    }
}
