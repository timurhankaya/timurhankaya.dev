{{-- Vampir Köylü moved to the games host: an old tab shows this in place of the game. --}}
<div class="game-missing" role="status">
    <div class="game-card game-card-back" aria-hidden="true"><span>→</span></div>
    <h2 class="game-title">{{ __('games.moved.title', ['game' => __('vampire.title')]) }}</h2>
    <p class="game-lead">{{ __('games.moved.description') }}</p>
    <a href="{{ $url }}" class="brand-button"><span>{{ __('games.moved.cta') }}</span><x-arrow dir="e" /></a>
</div>
