<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasExpenseAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->isSuperadmin()) {
            return $next($request);
        }

        $hasAccess = $user && $user->limitationAccess && $user->limitationAccess->canAccess('expenses');

        if (!$hasAccess) {
            return redirect()->route('dashboard')
                ->with('error', 'Anda tidak memiliki akses ke modul Biaya Operasional.');
        }

        return $next($request);
    }
}