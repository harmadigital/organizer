<?php

namespace App\Http\Middleware;

use App\Services\AppWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RememberAppSignIns
{
    /**
     * How long a sign-in from a phone or the phone app lasts: 30 days.
     */
    public const MINUTES = 60 * 24 * 30;

    /**
     * How long a desktop sign-in lasts: Laravel's default, 400 days.
     */
    public const DESKTOP_MINUTES = 60 * 24 * 400;

    /**
     * A sign-in from a phone or the phone app (app=1) keeps its "remember me" cookie for 30 days,
     * on the password step and on the 2FA step alike. Desktop sign-ins keep the default.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Set on every request, so a long-lived guard never carries one request's duration into the next.
        Auth::guard('web')->setRememberDuration(AppWorkspace::isPhone($request) || $request->boolean('app') ? self::MINUTES : self::DESKTOP_MINUTES);

        return $next($request);
    }
}
