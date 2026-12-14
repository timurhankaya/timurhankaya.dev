<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['publishing.posts_public' => false]);
    portfolioPost(['slug' => 'hidden-article']);
    caseStudy(['slug' => 'hidden-case', 'case_meta' => ['context' => 'founder']]);
});

$pages = ['/writing', '/writing/hidden-article', '/case-studies', '/case-studies/hidden-case', '/tr/yazilar', '/tr/vaka-incelemeleri/hidden-case'];

it('answers writing and case-study pages with an uncached 404 for guests and non-admin users', function () use ($pages) {
    foreach ([null, User::factory()->create()] as $user) {
        if ($user) {
            $this->actingAs($user);
        }
        foreach ($pages as $url) {
            $response = $this->get($url)->assertNotFound();
            expect($response->headers->get('Cache-Control'))->toContain('no-store')
                ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex');
        }
    }
});

it('does not redirect old writing paths into hidden pages', function () {
    $this->get('/blog')->assertNotFound();
    $this->get('/blog/hidden-article')->assertNotFound();
});

it('lets admins read the pages, marked noindex and never cached', function () use ($pages) {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    foreach ($pages as $url) {
        $response = $this->get($url)->assertOk();
        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex');
    }
});

it('keeps posts out of the sitemap, feed and llms.txt even when an admin requests them', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    foreach (['/sitemap.xml', '/feed.xml', '/llms.txt', '/tr/llms.txt', '/tr/feed.xml'] as $url) {
        $body = $this->get($url)->assertOk()->getContent();
        expect($body)->not->toContain('hidden-article')->not->toContain('hidden-case')
            ->not->toContain('/writing')->not->toContain('/case-studies')
            ->not->toContain('/yazilar')->not->toContain('/vaka-incelemeleri');
    }
});

it('shows guests no writing links, case-study links or feed on the home page, CV and 404', function () {
    foreach (['/', '/tr', '/cv', '/does-not-exist'] as $url) {
        $html = $this->get($url)->getContent();
        expect($html)->not->toContain('/writing')->not->toContain('/case-studies')
            ->not->toContain('/yazilar')->not->toContain('/vaka-incelemeleri')
            ->not->toContain('application/rss+xml');
    }
});

it('serves the same URLs again once posts are public', function () {
    config(['publishing.posts_public' => true]);
    $this->get('/writing/hidden-article')->assertOk();
    $this->get('/case-studies/hidden-case')->assertOk();
    expect($this->get('/sitemap.xml')->getContent())->toContain('hidden-article');
});
