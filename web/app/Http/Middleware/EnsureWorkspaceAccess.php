<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceAccess
{
    public function handle(Request $request, Closure $next, string $workspace): Response
    {
        abort_unless($request->user()?->canEnterWorkspace($workspace), 403);

        if ($workspace === 'supplier' && $request->user()->team_owner_id) {
            abort_if($request->routeIs('supplier.application.*', 'supplier.documents.*', 'supplier.notifications.*'), 403);
        }

        return $next($request);
    }
}
