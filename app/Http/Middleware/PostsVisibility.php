<?php

namespace App\Http\Middleware;

use App\Models\Post;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While posts are hidden, writing and case-study pages are a plain 404 for everyone but admins.
 * Admins get the page, marked noindex and never cached, so no shared cache can hand it to a guest.
 */
class PostsVisibility
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function handle(Request $request, Closure $next): Response
    {
        if (Post::arePublic()) {
            return $next($request);
        }
        abort_unless(Post::viewerCanSee(), 404, '', self::PRIVATE_HEADERS);

        $response = $next($request);
        $response->headers->add(self::PRIVATE_HEADERS);

        return $response;
    }
}
