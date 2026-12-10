<?php

namespace App\Livewire\Games\Concerns;

use App\Support\Games\GamesHost;
use Closure;

/**
 * For the Vampire components once the game has moved (games.vampire.moved). A tab opened before the switch keeps
 * polling and posting: every such request, typing included, gets a redirect to the same place on the games host
 * instead of a render, and no action runs, so the old room is never changed from here.
 */
trait MovedToGamesHost
{
    public function mountMovedToGamesHost(): void
    {
        $this->leaveForGamesHost();
    }

    public function hydrateMovedToGamesHost(): void
    {
        $this->leaveForGamesHost();
    }

    public function callMovedToGamesHost(string $methodName, array $params, Closure $returnEarly, mixed $metadata = null): void
    {
        if (GamesHost::vampireMoved()) {
            $returnEarly();
        }
    }

    private function leaveForGamesHost(): void
    {
        if (! GamesHost::vampireMoved()) {
            return;
        }
        $this->redirect($this->gamesHostUrl());
        $this->skipRender();
    }

    /** The same page on the games host: the landing, or this room. */
    abstract protected function gamesHostUrl(): string;
}
