<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePortalDomain
{
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        foreach (['buyer', 'supplier', 'admin'] as $candidate) {
            $domain = config("portals.$candidate.domain");
            if ($domain && $domain === $request->getHost() && $candidate !== $portal) {
                abort(404);
            }
        }

        return $next($request);
    }
}
