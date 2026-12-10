<?php

use App\Livewire\Games\Imposter\Index as ImposterIndex;
use App\Livewire\Games\Vampire\Index as VampireIndex;
use App\Livewire\Games\Vampire\Room as VampireRoom;
use App\Services\Imposter\ImposterRoomService;
use App\Services\Vampire\VampireRoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

/*
 * Vampir Köylü moves to its own host. One switch (games.vampire.moved, off by default) decides whether this site
 * still serves it; when on, every Vampire address redirects to the same path there and the site links there.
 */

uses(RefreshDatabase::class);

const GAMES_HOST = 'https://games.timurhankaya.dev';

beforeEach(function () {
    Cache::flush();
    session(['games.identity' => ['name' => 'Guest', 'color' => 'sky', 'emoji' => '🎭']]);
});

function moveVampire(bool $moved = true): void
{
    config(['games.vampire.moved' => $moved]);
}

/** Own-origin Vampire addresses, relative or absolute, in either language, also inside JSON. */
function ownVampireLinks(string $html): array
{
    $html = str_replace('\\/', '/', $html);
    $origin = preg_quote(rtrim((string) config('app.url'), '/'), '~');
    preg_match_all('~(?:'.$origin.'|["(>\\s])(?:/tr)?/(?:games/vampire|oyunlar/vampir-koylu)(?![\\w-])[^"<)\\s]*~', $html, $matches);

    return $matches[0];
}

it('ships switched off, pointing at the new host', function () {
    $defaults = require config_path('games.php');

    expect($defaults['vampire']['moved'])->toBeFalse()
        ->and($defaults['host'])->toBe(GAMES_HOST);
});

describe('switch off', function () {
    beforeEach(fn () => moveVampire(false));

    it('still serves Vampir Köylü on this site and lists it', function () {
        $this->get('/games/vampire')->assertOk();
        $this->get('/tr/oyunlar/vampir-koylu/ABCD12')->assertOk();

        $this->get('/games')->assertOk()->assertSee('href="'.url('/games/vampire').'"', false)->assertDontSee(GAMES_HOST);
        expect($this->get('/sitemap.xml')->getContent())->toContain('<loc>'.url('/games/vampire').'</loc>');
    });

    it('leaves the Livewire Vampire pages working', function () {
        Livewire::test(VampireIndex::class)->call('createRoom')->assertRedirectContains('/games/vampire/');
    });
});

describe('switch on: redirects', function () {
    beforeEach(fn () => moveVampire());

    it('sends every Vampire address to the same place on the new host', function (string $from, string $to) {
        $this->get($from)
            ->assertStatus(302)
            ->assertRedirect(GAMES_HOST.$to)
            ->assertHeader('Cache-Control', 'no-store, private');
    })->with([
        'EN landing' => ['/games/vampire', '/'],
        'EN landing, slash' => ['/games/vampire/', '/'],
        'EN landing, query' => ['/games/vampire?utm_source=card', '/?utm_source=card'],
        'TR landing' => ['/tr/oyunlar/vampir-koylu', '/tr'],
        'TR landing, query' => ['/tr/oyunlar/vampir-koylu?ref=qr', '/tr?ref=qr'],
        'EN room' => ['/games/vampire/ABCD12', '/games/vampire/ABCD12'],
        'EN room, query' => ['/games/vampire/ABCD12?join=1&x=y', '/games/vampire/ABCD12?join=1&x=y'],
        'EN room, slash' => ['/games/vampire/ABCD12/', '/games/vampire/ABCD12'],
        'EN room, lower case' => ['/games/vampire/abcd12', '/games/vampire/abcd12'],
        'TR room' => ['/tr/oyunlar/vampir-koylu/ABCD12', '/tr/oyunlar/vampir-koylu/ABCD12'],
        'TR room, query' => ['/tr/oyunlar/vampir-koylu/ABCD12?join=1', '/tr/oyunlar/vampir-koylu/ABCD12?join=1'],
        'EN create' => ['/games/vampire/new', '/games/vampire/new'],
        'TR create' => ['/tr/oyunlar/vampir-koylu/yeni', '/tr/oyunlar/vampir-koylu/yeni'],
        'EN path under /tr' => ['/tr/games/vampire/ABCD12', '/tr/oyunlar/vampir-koylu/ABCD12'],
        'TR path without /tr' => ['/oyunlar/vampir-koylu/ABCD12', '/tr/oyunlar/vampir-koylu/ABCD12'],
        'TR landing without /tr' => ['/oyunlar/vampir-koylu', '/tr'],
    ]);

    it('answers HEAD requests the same way', function () {
        $this->call('HEAD', '/games/vampire/ABCD12')->assertStatus(302)->assertRedirect(GAMES_HOST.'/games/vampire/ABCD12');
    });

    it('uses the configured host', function () {
        config(['games.host' => 'https://play.example.test/']);

        $this->get('/tr/oyunlar/vampir-koylu/ABCD12')->assertRedirect('https://play.example.test/tr/oyunlar/vampir-koylu/ABCD12');
    });

    it('leaves addresses that only look alike', function (string $path) {
        expect((string) $this->get($path)->headers->get('Location'))->not->toStartWith(GAMES_HOST);
    })->with(['/games/vampires', '/games/imposter', '/games', '/tr/oyunlar', '/tr/oyunlar/kelime-casusu']);
});

describe('switch on: links', function () {
    beforeEach(fn () => moveVampire());

    it('links pages to the new host and nowhere to the old Vampire addresses', function (string $path) {
        $html = $this->get($path)->assertOk()->getContent();

        expect(ownVampireLinks($html))->toBe([]);
    })->with(['/', '/tr', '/games', '/tr/oyunlar', '/games/imposter', '/tr/oyunlar/kelime-casusu', '/llms.txt', '/tr/llms.txt']);

    it('shows a tkaya Games card where Vampir Köylü was listed, and keeps Word Imposter', function (string $path, string $landing) {
        $this->get($path)->assertOk()
            ->assertSee('href="'.GAMES_HOST.$landing.'"', false)
            ->assertSee('tkaya Games')
            ->assertSee('Word Imposter')
            ->assertSee('href="'.url($path === '/games' ? '/games/imposter' : '/tr/oyunlar/kelime-casusu').'"', false);
    })->with([['/games', '/'], ['/tr/oyunlar', '/tr']]);

    it('lists the moved game at its new address in the games page data', function () {
        $html = $this->get('/games')->getContent();

        expect($html)->toContain('"url":"'.GAMES_HOST.'/"');
    });

    it('sends the Vampir Köylü case study play button to the new host', function () {
        caseStudy(['slug' => 'game-story', 'project_key' => 'vampir-koylu', 'case_meta' => ['project_name' => 'Vampir Köylü', 'context' => 'personal', 'period' => '2026']]);

        $html = $this->get('/case-studies/game-story')->assertOk()->getContent();

        expect(ownVampireLinks($html))->toBe([])->and($html)->toContain('href="'.GAMES_HOST.'/"');
    });

    it('drops the moved addresses from the sitemap', function () {
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        expect(ownVampireLinks($xml))->toBe([])
            ->and($xml)->toContain('<loc>'.url('/games/imposter').'</loc>')
            ->and($xml)->toContain('<loc>'.url('/tr/oyunlar/kelime-casusu').'</loc>');
    });

    it('tells crawlers the sitemap changed when the switch flips, either way', function () {
        moveVampire(false);
        $before = $this->get('/sitemap.xml')->headers->get('Last-Modified');

        $this->travel(1)->day();
        moveVampire();
        $this->get('/sitemap.xml', ['If-Modified-Since' => $before])->assertOk();
        $moved = $this->get('/sitemap.xml')->headers->get('Last-Modified');
        expect(strtotime($moved))->toBeGreaterThan(strtotime($before));

        $this->travel(1)->day();
        moveVampire(false);
        $this->get('/sitemap.xml', ['If-Modified-Since' => $moved])->assertOk()->assertSee('<loc>'.url('/games/vampire').'</loc>', false);
    });
});

describe('switch on: open Livewire tabs', function () {
    beforeEach(fn () => moveVampire(false));

    it('shows a stale room tab the moved notice with the link, without running its action', function () {
        $rooms = app(VampireRoomService::class);
        $created = $rooms->createRoom('Host');
        $joined = $rooms->joinRoom($created['code'], 'Guest');
        session(['vampire.player.'.$created['code'] => $joined['playerId']]);
        $tab = Livewire::test(VampireRoom::class, ['roomCode' => $created['code']]);
        $before = $rooms->getRoom($created['code']);

        moveVampire();

        $tab->call('refreshRoom')
            ->assertSee('Vampire Village has moved')
            ->assertSeeHtml('href="'.GAMES_HOST.'/"')
            ->assertDontSeeHtml('wire:poll')
            ->assertNoRedirect();
        $tab->call('leave')->assertNoRedirect()->assertSee('Vampire Village has moved');
        expect($rooms->getRoom($created['code']))->toBe($before);
    });

    it('links a stale Turkish tab to the Turkish landing', function () {
        $code = app(VampireRoomService::class)->createRoom('Host')['code'];
        app()->setLocale('tr');
        $tab = Livewire::test(VampireRoom::class, ['roomCode' => $code]);

        moveVampire();

        $tab->call('refreshRoom')->assertSee('Vampir Köylü taşındı')->assertSeeHtml('href="'.GAMES_HOST.'/tr"');
    });

    it('shows a stale entry tab the notice, even when it only types, and creates no room', function () {
        $tab = Livewire::test(VampireIndex::class);

        moveVampire();

        $tab->set('roomCode', 'AB')->assertSee('Vampire Village has moved');
        $tab->call('createRoom')->assertNoRedirect()->assertSee('Vampire Village has moved');
        expect(collect(session()->all())->keys()->filter(fn (string $key) => str_starts_with($key, 'vampire.player.')))->toBeEmpty();
    });

    it('answers a real Livewire request from a page opened before the switch', function () {
        $html = $this->get('/tr/oyunlar/vampir-koylu')->assertOk()->getContent();
        preg_match_all('~wire:snapshot="([^"]+)"~', $html, $matches);
        $snapshot = collect($matches[1])->map(fn (string $raw) => html_entity_decode($raw))
            ->first(fn (string $raw) => data_get(json_decode($raw, true), 'memo.name') === 'games.vampire.index');
        expect($snapshot)->toBeString();

        moveVampire();

        $update = $this->withHeader('X-Livewire', 'true')->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $snapshot, 'updates' => (object) [], 'calls' => [['path' => '', 'method' => 'createRoom', 'params' => []]],
        ]]])->assertOk();

        expect($update->json('components.0.effects.redirect'))->toBeNull()
            ->and($update->json('components.0.effects.html'))->toContain('Vampir Köylü taşındı')->toContain('href="'.GAMES_HOST.'/tr"');
    });
});

describe('switch on: Kelime Casusu', function () {
    beforeEach(fn () => moveVampire());

    it('still serves its pages', function (string $path) {
        $this->get($path)->assertOk();
    })->with(['/games/imposter', '/tr/oyunlar/kelime-casusu', '/games/imposter/ABCD12', '/tr/oyunlar/kelime-casusu/ABCD12']);

    it('still creates, joins and starts a game', function () {
        $created = Livewire::test(ImposterIndex::class)->call('createRoom')->assertRedirectContains(url('/games/imposter/'));
        $code = basename((string) $created->effects['redirect']);
        $rooms = app(ImposterRoomService::class);
        $rooms->joinRoom($code, 'P2');

        Livewire::test(ImposterIndex::class)->set('roomCode', $code)->call('joinRoom')
            ->assertSet('error', null)->assertRedirect(url('/games/imposter/'.$code));

        $room = $rooms->getRoom($code);
        expect($room['players'])->toHaveCount(3)
            ->and($rooms->startGame($code, $room['hostPlayerId'])['status'])->toBe('started');
    });
});
