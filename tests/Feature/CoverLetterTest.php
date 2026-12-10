<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

it('prints the localized cover letter as a page saved to PDF', function (string $locale, string $path, string $cvPath) {
    $letter = json_decode(file_get_contents(resource_path("content/portfolio.{$locale}.json")), true, flags: JSON_THROW_ON_ERROR)['cover_letter'];
    $years = (string) (now()->year - 2019);
    $html = html_entity_decode($this->get($path)->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);

    expect($html)->toContain($letter['greeting'])
        ->toContain(str_replace(':years', $years, $letter['opening']))
        ->not->toContain(':years')
        ->toContain($letter['practice'])
        ->toContain('<meta name="robots" content="noindex,follow">')
        ->toContain('onclick="window.print()"')
        ->toContain('href="'.url($cvPath).'"');
    foreach ($letter['products'] as $product) {
        expect($html)->toContain('<strong>'.$product['name'].':</strong> '.$product['description']);
    }
})->with([
    'English' => ['en', '/cover-letter', '/cv'],
    'Turkish' => ['tr', '/tr/on-yazi', '/tr/ozgecmis'],
]);

it('links the CV to the cover letter in its language', function (string $cvPath, string $letterPath) {
    expect($this->get($cvPath)->assertOk()->getContent())->toContain('href="'.url($letterPath).'"');
})->with([
    'English' => ['/cv', '/cover-letter'],
    'Turkish' => ['/tr/ozgecmis', '/tr/on-yazi'],
]);
