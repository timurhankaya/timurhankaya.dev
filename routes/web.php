<?php

use App\Http\Controllers\ContactRequestController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PreviewPostController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\PostsVisibility;
use App\Models\Post;
use App\Services\Portfolio\PortfolioContentService;
use App\Services\Portfolio\PortfolioProjects;
use App\Support\IndexNow;
use App\Support\LocalizedRoutes;
use App\Support\Seo;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/site.webmanifest', [SitemapController::class, 'manifest'])->name('manifest');
// One address for both languages; the form sends its locale and the visitor returns to their page.
Route::post('/contact-requests', [ContactRequestController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

Route::get('/admin/preview/posts/{id}', PreviewPostController::class)->whereNumber('id')->name('admin.posts.preview');

foreach (config('retired_urls', []) as $path => $locale) {
    Route::view($path, 'errors.410', [], 410, ['X-Robots-Tag' => 'noindex, nofollow'])
        ->defaults('locale', $locale);
}

foreach (Seo::supportedLocales() as $locale) {
    Route::prefix($locale === 'en' ? '' : $locale)->name($locale.'.')->group(function () use ($locale): void {
        $path = fn (string $name): string => '/'.LocalizedRoutes::PATHS[$name][$locale];
        $register = function (string $name, $action) use ($path, $locale) {
            return Route::get($path($name), $action)->defaults('locale', $locale)->name($name);
        };
        $register('home', function (PortfolioContentService $portfolio, PortfolioProjects $projects) use ($locale) {
            // Choosing a language changes the remembered preference, so the redirect must reach the server every time.
            if (request()->query->has('lang')) {
                return redirect(Seo::route('home'), 302)->header('Cache-Control', 'no-store, private');
            }
            if ($locale === 'en' && app()->getLocale() === 'tr') {
                return redirect(Seo::route('home'), 302)->header('Vary', 'Accept-Language, Cookie')->header('Cache-Control', 'private, no-cache');
            }

            return view('pages.home', ['content' => $portfolio->get(), 'featuredProjects' => $projects->featured()]);
        });
        $register('contact', fn (PortfolioContentService $portfolio) => view('pages.contact', ['content' => $portfolio->get()]));
        $register('cv', fn () => view('pages.cv'));
        $register('cover-letter', fn () => view('pages.cover-letter'));
        $register('games.index', fn () => view('pages.games.index'));
        foreach (['imposter', 'vampire'] as $game) {
            $register('games.'.$game.'.index', fn () => view('pages.games.'.$game.'.index'));
            $register('games.'.$game.'.room', fn (string $roomCode) => view('pages.games.'.$game.'.room', compact('roomCode')))->where('roomCode', '[A-Z0-9]{4,10}');
        }
        $register('blog.index', [PostController::class, 'index'])->middleware(PostsVisibility::class);
        $register('blog.show', [PostController::class, 'show'])->middleware(PostsVisibility::class);
        $register('case-studies.index', [PostController::class, 'caseIndex'])->middleware(PostsVisibility::class);
        $register('case-studies.show', [PostController::class, 'caseShow'])->middleware(PostsVisibility::class);
        $register('llms', LlmsController::class);
        $register('feed', FeedController::class);
        $register('preview.typography', function () {
            abort_unless(app()->isLocal(), 404);

            return response()->view('pages.article-preview')->header('X-Robots-Tag', 'noindex, nofollow');
        });
    });
}

// IndexNow proves ownership with a root-level file named after the key; any other name stays a 404.
Route::get('/{indexNowKey}.txt', function (string $indexNowKey) {
    $key = IndexNow::key();
    abort_unless($key !== null && hash_equals($key, $indexNowKey), 404);

    return response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->where('indexNowKey', '[A-Za-z0-9-]{8,128}');

// Resolve old bookmarks and mixed-language paths to their canonical translation.
Route::get('/{legacyPath?}', function (?string $legacyPath = null) {
    $segments = explode('/', trim($legacyPath ?? '', '/'));
    $prefix = in_array($segments[0] ?? null, Seo::supportedLocales(), true) ? array_shift($segments) : null;
    $match = LocalizedRoutes::match(implode('/', $segments));
    abort_unless($match !== null, 404);
    // Old writing and case-study paths must not redirect into pages that are hidden right now.
    abort_if(str_starts_with($match['name'], 'blog.') || str_starts_with($match['name'], 'case-studies.') ? ! Post::viewerCanSee() : false, 404);
    if (isset($match['parameters']['slug'])) {
        abort_unless(Post::published()->withPublicSlug(rawurldecode($match['parameters']['slug']))->exists(), 404);
    }
    $locale = $prefix ?? Seo::currentLocale();
    $permanent = $legacyPath !== null || in_array(request()->query('lang'), Seo::supportedLocales(), true);

    return redirect(Seo::localizedUrl(request()->fullUrl(), $locale), $permanent ? 301 : 302)
        ->header('Vary', 'Accept-Language, Cookie')->header('Cache-Control', 'private, no-cache');
})->where('legacyPath', '.*');
