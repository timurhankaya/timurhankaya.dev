<?php

use App\Support\StructuredData;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('presents the same title without a founder identity', function () {
    $this->get('/')->assertOk()->assertSee('Software &amp; AI Developer', false)->assertDontSee('Co-founder')->assertDontSee('CTO');
    $this->get('/tr')->assertOk()->assertSee('Software &amp; AI Developer', false)->assertDontSee('Kurucu ortak')->assertDontSee('kurucu ortağı');
    expect(StructuredData::person('en')['jobTitle'])->toBe('Software & AI Developer')
        ->and(StructuredData::person('tr')['jobTitle'])->toBe('Software & AI Developer');
});

it('describes Monafy with the approved market names in both languages', function () {
    foreach (['tr' => 'Türkiye ve ABD borsaları', 'en' => 'Turkish and US stock markets'] as $locale => $phrase) {
        $content = json_decode(file_get_contents(resource_path("content/portfolio.$locale.json")), true);
        $project = collect($content['projects']['sections'])->flatMap(fn ($s) => $s['items'])->firstWhere('key', 'monafy');
        expect($project['description'])->toContain($phrase)->not->toContain('Nasdaq');
    }
});
