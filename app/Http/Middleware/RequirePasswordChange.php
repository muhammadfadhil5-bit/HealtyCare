<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->must_change_password && ! in_array($request->route()?->getName(), ['account.password.change', 'account.password.update', 'logout'], true)) {
            return redirect()->route('account.password.change');
        }
        return $next($request);
    }
}
