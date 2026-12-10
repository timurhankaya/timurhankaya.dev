<?php

namespace App\Livewire\Games\Concerns;

use App\Support\Games\GamesHost;
use Closure;
use Illuminate\View\View;

/**
 * For the Vampire components once the game has moved (games.vampire.moved). A tab opened before the switch keeps
 * polling and posting: no action runs any more, so the old room is never changed from here, and the component renders
 * a short "the game moved" notice with a link to the games host instead of the game. The notice has no poll, so the
 * tab goes quiet. Rooms do not carry over, so the link is the host's landing, not the old room code.
 */
trait MovedToGamesHost
{
    public function callMovedToGamesHost(string $methodName, array $params, Closure $returnEarly, mixed $metadata = null): void
    {
        if (GamesHost::vampireMoved()) {
            $returnEarly();
        }
    }

    /** The notice to render instead of the game, or null while the game is still served here. */
    protected function movedNotice(): ?View
    {
        return GamesHost::vampireMoved() ? view('livewire.games.moved', ['url' => GamesHost::landing()]) : null;
    }
}
