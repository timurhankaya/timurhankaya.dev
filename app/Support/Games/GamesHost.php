<?php

namespace App\Support\Games;

use App\Support\LocalizedRoutes;
use App\Support\Seo;

/**
 * Vampir Köylü moves to its own host with the same paths. While `games.vampire.moved` is off this site serves it as
 * before; once on, every link goes through vampireUrl() to the games host and redirectFor() sends old addresses
 * there. The switch is read per request, so a cached route table works either way.
 */
final class GamesHost
{
    public static function vampireMoved(): bool
    {
        return (bool) config('games.vampire.moved');
    }

    public static function origin(): string
    {
        return rtrim((string) config('games.host'), '/');
    }

    /** The games host's landing page in a language: `/` or `/tr`. */
    public static function landing(?string $locale = null): string
    {
        return self::origin().(($locale ?? Seo::currentLocale()) === 'tr' ? '/tr' : '/');
    }

    /** Where Vampir Köylü (or one of its rooms) is played: this site, or the games host once moved. */
    public static function vampireUrl(?string $roomCode = null, ?string $locale = null): string
    {
        $locale ??= Seo::currentLocale();
        if (! self::vampireMoved()) {
            return Seo::route($roomCode === null ? 'games.vampire.index' : 'games.vampire.room', array_filter(['roomCode' => $roomCode]), $locale);
        }

        return $roomCode === null ? self::landing($locale) : self::origin().self::hostPath($locale).'/'.$roomCode;
    }

    /**
     * The games host address for a Vampire address of this site, or null for any other path. Either language's path
     * is accepted with or without `/tr` (as the legacy redirects do); a `/tr` prefix or the Turkish path picks
     * Turkish. Whatever follows the game path (a room code, `new`, `yeni`) is kept as it is.
     */
    public static function redirectFor(string $path, ?string $query): ?string
    {
        $segments = array_values(array_filter(explode('/', $path), fn (string $segment): bool => $segment !== ''));
        $prefixed = ($segments[0] ?? null) === 'tr';
        if ($prefixed) {
            array_shift($segments);
        }
        $path = implode('/', $segments);

        foreach (Seo::supportedLocales() as $pathLocale) {
            $base = self::vampirePath($pathLocale);
            if ($path !== $base && ! str_starts_with($path, $base.'/')) {
                continue;
            }
            $locale = $prefixed ? 'tr' : $pathLocale;
            $rest = substr($path, strlen($base));
            $target = $rest === '' ? self::landing($locale) : self::origin().self::hostPath($locale).$rest;

            return $target.($query !== null && $query !== '' ? '?'.$query : '');
        }

        return null;
    }

    /** The game's path in a language, without the language prefix: `games/vampire`, `oyunlar/vampir-koylu`. */
    private static function vampirePath(string $locale): string
    {
        return LocalizedRoutes::PATHS['games.vampire.index'][$locale];
    }

    /** The same path on the games host, which prefixes Turkish with `/tr` as this site does. */
    private static function hostPath(string $locale): string
    {
        return ($locale === 'en' ? '' : '/'.$locale).'/'.self::vampirePath($locale);
    }
}
