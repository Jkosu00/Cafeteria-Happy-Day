<?php

namespace App\Http\Middleware;

use App\Support\BusinessWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class ActiveBusinessUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! BusinessWorkspace::admits($request->user())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}

