<?php

namespace App\Http\Middleware;

use App\Support\Games\GamesHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Once Vampir Köylü has moved (games.vampire.moved), every Vampire address of this site, in either language, with
 * or without a room code, goes to the same path on the games host. It runs before routing and the trailing-slash
 * redirect, so it is one hop for every shape. A 302 that browsers do not store: rooms live for hours and the switch
 * can be turned back, which a cached 301 would ignore.
 */
class RedirectMovedVampire
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() || ! GamesHost::vampireMoved()) {
            return $next($request);
        }
        $target = GamesHost::redirectFor($request->getPathInfo(), $request->getQueryString());

        return $target === null ? $next($request) : redirect()->away($target, 302)->header('Cache-Control', 'no-store, private');
    }
}
