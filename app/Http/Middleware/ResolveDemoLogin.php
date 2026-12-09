<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveDemoLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isLocal() && $request->isMethod('POST') && $request->routeIs('login.store')) {
            $input = $request->input('email');
            $login = is_string($input) ? strtolower(trim($input)) : '';
            $demoLogins = config()->array('dtr.demo_logins');

            if (isset($demoLogins[$login])) {
                $request->merge(['email' => $demoLogins[$login]]);
            }
        }

        return $next($request);
    }
}
