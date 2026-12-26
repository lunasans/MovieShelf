<?php

namespace App\Support;

use App\Models\Movie;
use App\Models\Setting;

/**
 * Sortierung der Filmliste.
 *
 * Angemeldete Nutzer haben ihre Wahl am Konto (users.movie_sort), Gaeste in
 * der Sitzung. Ohne eigene Wahl gilt die Vorgabe aus den Einstellungen.
 */
class MovieSort
{
    public const DEFAULT = 'title';

    public const SETTING_KEY = 'default_movie_sort';

    /** Schluessel => [Spalte, Richtung, Beschriftung] */
    private const OPTIONS = [
        'title' => ['title', 'asc', 'Title A–Z'],
        'title_desc' => ['title', 'desc', 'Title Z–A'],
        'added_desc' => [Movie::ADDED_AT, 'desc', 'Recently added'],
        'purchased_desc' => ['purchase_date', 'desc', 'Recently purchased'],
        'purchased' => ['purchase_date', 'asc', 'First purchased'],
        'number' => ['collection_no', 'asc', 'Collection number'],
        'number_desc' => ['collection_no', 'desc', 'Collection number, highest first'],
        'year_desc' => ['year', 'desc', 'Year, newest first'],
        'year' => ['year', 'asc', 'Year, oldest first'],
        'rating_desc' => ['rating', 'desc', 'Best rating'],
        'price_desc' => ['purchase_price', 'desc', 'Highest price'],
        'price' => ['purchase_price', 'asc', 'Lowest price'],
        'runtime_desc' => ['runtime', 'desc', 'Longest runtime'],
        'runtime' => ['runtime', 'asc', 'Shortest runtime'],
    ];

    /** @return array<string, string> Schluessel => uebersetzte Beschriftung */
    public static function labels(): array
    {
        return array_map(fn ($option) => __($option[2]), self::OPTIONS);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::OPTIONS);
    }

    /** Die Sortierung, die fuer den aktuellen Besucher gilt. */
    public static function current(): string
    {
        $own = auth()->check() ? auth()->user()->movie_sort : session('movie_sort');

        foreach ([$own, Setting::get(self::SETTING_KEY)] as $key) {
            if (is_string($key) && isset(self::OPTIONS[$key])) {
                return $key;
            }
        }

        return self::DEFAULT;
    }

    public static function remember(string $key): void
    {
        auth()->check()
            ? auth()->user()->update(['movie_sort' => $key])
            : session(['movie_sort' => $key]);
    }

    /** Bei einer Suche stehen Titeltreffer vorn, danach gilt die gewaehlte Sortierung. */
    public static function apply($query, string $key)
    {
        $term = request()->query('q');
        if (is_string($term) && trim($term) !== '') {
            self::byRelevance($query, trim($term));
        }

        [$column, $direction] = self::OPTIONS[$key] ?? self::OPTIONS[self::DEFAULT];

        if ($column === 'title') {
            return self::byTitle($query, $direction);
        }

        // Filme ohne Angabe immer ans Ende. SQLite und MariaDB stellen NULL
        // sonst bei aufsteigender Reihenfolge nach vorn.
        // Spalte oder Ausdruck wie Movie::ADDED_AT, beides stammt aus OPTIONS
        $query->orderByRaw("({$column}) IS NULL")->orderByRaw("({$column}) ".($direction === 'desc' ? 'DESC' : 'ASC'));

        return self::byTitle($query, 'asc');
    }

    /**
     * 0: Titel beginnt mit dem Suchbegriff, 1: Titel enthaelt ihn, auch bei
     * einem Teil des Box-Sets, 2: Treffer in einem anderen Feld.
     */
    private static function byRelevance($query, string $term): void
    {
        $query->orderByRaw(
            "CASE WHEN movies.title LIKE ? OR movies.sort_title LIKE ? THEN 0
                WHEN movies.title LIKE ? OR movies.original_title LIKE ? THEN 1
                WHEN EXISTS (SELECT 1 FROM movies AS parts WHERE parts.boxset_parent = movies.id
                    AND (parts.title LIKE ? OR parts.original_title LIKE ?)) THEN 1
                ELSE 2 END",
            ["{$term}%", "{$term}%", "%{$term}%", "%{$term}%", "%{$term}%", "%{$term}%"]
        );
    }

    /** Nach Sortiertitel, sonst Titel; die ID haelt das Blaettern stabil. */
    private static function byTitle($query, string $direction)
    {
        return $query
            ->orderByRaw("COALESCE(NULLIF(sort_title, ''), title) ".($direction === 'desc' ? 'DESC' : 'ASC'))
            ->orderBy('id');
    }
}
