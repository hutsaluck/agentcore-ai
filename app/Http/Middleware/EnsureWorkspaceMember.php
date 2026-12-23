<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureWorkspaceMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();
        abort_unless($member?->tenant_id && $member->disabled_at === null, 403);

        return $next($request);
    }
}
