<?php

namespace App\Livewire\Games\Imposter;

use App\Services\Imposter\ImposterRoomService;
use App\Support\GameIdentity;
use App\Support\Seo;
use App\Support\VisitorIp;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class Index extends Component
{
    public string $roomCode = '';

    public string $createPassword = '';

    public string $joinPassword = '';

    public ?string $error = null;

    public function createRoom(ImposterRoomService $rooms): mixed
    {
        $this->error = null;

        if (! GameIdentity::exists()) {
            $this->error = (string) __('imposter.identityRequired');

            return null;
        }

        $validated = $this->validate([
            'createPassword' => ['nullable', 'string', 'max:32'],
        ]);

        // Counted after validation, so only rooms that are really created use up the visitor's hour.
        $key = 'imposter-room-create:'.VisitorIp::of(request());
        if (RateLimiter::tooManyAttempts($key, (int) config('games.imposter.limits.rooms_per_hour'))) {
            $this->error = (string) __('imposter.errors.too_many_rooms');

            return null;
        }
        RateLimiter::hit($key, 3600);

        $created = $rooms->createRoom(
            GameIdentity::name(),
            $validated['createPassword'] ?: null,
            GameIdentity::color(),
            GameIdentity::emoji(),
        );

        session()->put($this->playerSessionKey($created['code']), $created['hostPlayerId']);

        return redirect(Seo::route('games.imposter.room', ['roomCode' => $created['code']]));
    }

    public function joinRoom(ImposterRoomService $rooms): mixed
    {
        $this->error = null;

        if (! GameIdentity::exists()) {
            $this->error = (string) __('imposter.identityRequired');

            return null;
        }

        $validated = $this->validate([
            'roomCode' => ['required', 'string', 'min:4', 'max:10'],
            'joinPassword' => ['nullable', 'string', 'max:32'],
        ]);

        $code = strtoupper(trim($validated['roomCode']));

        try {
            $joined = $rooms->joinRoom(
                $code,
                GameIdentity::name(),
                $validated['joinPassword'] ?: null,
                GameIdentity::color(),
                GameIdentity::emoji(),
            );
        } catch (\InvalidArgumentException $e) {
            // Same notices as the room page; this page shows them in its alert box.
            if (! in_array($e->getMessage(), ['wrong_password', 'game_started', 'rate_limited'], true)) {
                throw $e;
            }
            $this->error = (string) __('imposter.errors.'.$e->getMessage());

            return null;
        }

        if ($joined === null) {
            $this->error = (string) __('imposter.roomNotFoundDesc');

            return null;
        }

        session()->put($this->playerSessionKey($code), $joined['playerId']);

        return redirect(Seo::route('games.imposter.room', ['roomCode' => $code]));
    }

    #[On('identity-saved')]
    public function onIdentitySaved(): void {}

    private function playerSessionKey(string $code): string
    {
        return 'imposter.player.'.$code;
    }

    public function render(): View
    {
        return view('livewire.games.imposter.index', [
            'hasIdentity' => GameIdentity::exists(),
        ]);
    }
}
