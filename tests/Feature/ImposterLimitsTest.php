<?php

use App\Livewire\Games\Imposter\Index;
use App\Livewire\Games\Imposter\Room;
use App\Services\Imposter\ImposterRoomService;
use App\Support\VisitorIp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Kelime Casusu rooms are created and joined from the website without an account, so creating rooms is limited per
 * visitor and wrong passwords are limited per room (shared by every visitor, so one room cannot be guessed from
 * many addresses).
 */

beforeEach(function () {
    Cache::flush();
    session(['games.identity' => ['name' => 'Guest', 'color' => 'sky', 'emoji' => '🎭']]);
    config([
        'games.imposter.limits.rooms_per_hour' => 3,
        'games.imposter.limits.wrong_passwords_per_minute' => 4,
    ]);
});

// Livewire's test requests all come from 127.0.0.1 (it drops custom headers after the first render), so another
// visitor is simulated by filling their limiter key. Each call is a fresh page.
function createImposterRoom(): Testable
{
    return Livewire::test(Index::class)->call('createRoom');
}

function joinImposterRoom(string $code, string $password): Testable
{
    return Livewire::test(Index::class)
        ->set('roomCode', $code)
        ->set('joinPassword', $password)
        ->call('joinRoom');
}

describe('room creation', function () {
    it('creates rooms while a visitor is under the limit', function () {
        foreach (range(1, 3) as $n) {
            createImposterRoom()->assertSet('error', null)->assertRedirect();
        }
    });

    it('refuses the next room once a visitor reaches the limit, without creating it', function () {
        foreach (range(1, 3) as $n) {
            createImposterRoom();
        }

        createImposterRoom()
            ->assertSet('error', 'You have created many rooms in a short time. Wait a little and try again.')
            ->assertNoRedirect();
    });

    it('counts each visitor on their own address', function () {
        foreach (range(1, 3) as $n) {
            RateLimiter::hit('imposter-room-create:203.0.113.7', 3600);
        }

        createImposterRoom()->assertSet('error', null)->assertRedirect();

        foreach (range(1, 2) as $n) {
            createImposterRoom();
        }
        createImposterRoom()->assertNoRedirect();
    });

    it('takes the visitor address from Cloudflare', function () {
        $request = Request::create('/', server: ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7']);

        expect(VisitorIp::of($request))->toBe('203.0.113.7');
    });

    it('lets the visitor create rooms again once the hour has passed', function () {
        foreach (range(1, 3) as $n) {
            createImposterRoom();
        }
        createImposterRoom()->assertNoRedirect();

        $this->travel(61)->minutes();

        createImposterRoom()->assertSet('error', null)->assertRedirect();
    });

    it('explains the limit in Turkish on the Turkish page', function () {
        app()->setLocale('tr');
        foreach (range(1, 3) as $n) {
            createImposterRoom();
        }

        createImposterRoom()->assertSet('error', 'Kısa sürede çok fazla oda kurdun. Biraz bekleyip tekrar dene.');
    });

    it('ships with config defaults', function () {
        $defaults = require config_path('games.php');

        expect($defaults['imposter']['limits'])->toBe(['rooms_per_hour' => 20, 'wrong_passwords_per_minute' => 10]);
    });
});

describe('wrong room passwords', function () {
    it('shares one counter per room across visitors and then refuses even the right password', function () {
        $code = app(ImposterRoomService::class)->createRoom('Host', 'secret')['code'];

        foreach (range(1, 4) as $visitor) { // four visitors, one fresh page each
            joinImposterRoom($code, 'guess')->assertSet('error', 'Wrong room password.');
        }

        joinImposterRoom($code, 'guess')
            ->assertSet('error', 'Too many wrong passwords for this room. Wait a minute and try again.');
        joinImposterRoom($code, 'secret')
            ->assertSet('error', 'Too many wrong passwords for this room. Wait a minute and try again.')
            ->assertNoRedirect();

        expect(app(ImposterRoomService::class)->getRoom($code)['players'])->toHaveCount(1);
    });

    it('opens the room again after a minute', function () {
        $rooms = app(ImposterRoomService::class);
        $code = $rooms->createRoom('Host', 'secret')['code'];
        foreach (range(1, 4) as $n) {
            expect(fn () => $rooms->joinRoom($code, 'P'.$n, 'guess'))->toThrow(InvalidArgumentException::class, 'wrong_password');
        }
        expect(fn () => $rooms->joinRoom($code, 'P5', 'secret'))->toThrow(InvalidArgumentException::class, 'rate_limited');

        $this->travel(61)->seconds();

        expect($rooms->joinRoom($code, 'P5', 'secret'))->not->toBeNull();
    });

    it('never counts the right password, so a full party can join', function () {
        $rooms = app(ImposterRoomService::class);
        $code = $rooms->createRoom('Host', 'secret')['code'];

        foreach (range(1, 10) as $n) {
            expect($rooms->joinRoom($code, 'P'.$n, 'secret'))->not->toBeNull();
        }

        expect(fn () => $rooms->joinRoom($code, 'Late', 'guess'))->toThrow(InvalidArgumentException::class, 'wrong_password');
    });

    it('keeps each room on its own counter', function () {
        $rooms = app(ImposterRoomService::class);
        $locked = $rooms->createRoom('Host', 'secret')['code'];
        $other = $rooms->createRoom('Host', 'secret')['code'];
        foreach (range(1, 4) as $n) {
            rescue(fn () => $rooms->joinRoom($locked, 'P'.$n, 'guess'), report: false);
        }

        expect($rooms->joinRoom($other, 'Friend', 'secret'))->not->toBeNull();
    });

    it('leaves rooms without a password alone', function () {
        $rooms = app(ImposterRoomService::class);
        $code = $rooms->createRoom('Host')['code'];

        foreach (range(1, 10) as $n) {
            expect($rooms->joinRoom($code, 'P'.$n, 'anything'))->not->toBeNull();
        }
    });

    it('shows the room page notice in both languages', function () {
        $rooms = app(ImposterRoomService::class);
        $code = $rooms->createRoom('Host', 'secret')['code'];
        foreach (range(1, 4) as $n) {
            rescue(fn () => $rooms->joinRoom($code, 'P'.$n, 'guess'), report: false);
        }

        Livewire::test(Room::class, ['roomCode' => $code])
            ->set('joinPassword', 'secret')
            ->call('join')
            ->assertHasErrors(['joinPassword'])
            ->assertSee('Too many wrong passwords for this room. Wait a minute and try again.');

        app()->setLocale('tr');
        Livewire::test(Room::class, ['roomCode' => $code])
            ->set('joinPassword', 'secret')
            ->call('join')
            ->assertSee('Bu oda için çok fazla yanlış şifre denendi. Bir dakika bekleyip tekrar dene.');
    });

    it('shows the game started notice on the index page instead of failing', function () {
        $rooms = app(ImposterRoomService::class);
        $created = $rooms->createRoom('Host');
        $rooms->joinRoom($created['code'], 'P2');
        $rooms->joinRoom($created['code'], 'P3');
        $rooms->startGame($created['code'], $created['hostPlayerId']);

        joinImposterRoom($created['code'], '')->assertSet('error', 'The game has already started.')->assertNoRedirect();
    });
});
