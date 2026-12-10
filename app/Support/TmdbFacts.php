<?php

namespace App\Support;

/**
 * Originaltitel und Produktionslaender aus einer TMDb-Antwort, in derselben
 * Schreibweise wie der DVD-Profiler-Import.
 */
class TmdbFacts
{
    /** TMDb-Name => Name in DVD Profiler, damit beide Quellen gleich aussehen. */
    private const COUNTRY_NAMES = ['United States of America' => 'United States'];

    /** @return array{original_title: ?string, countries: ?string} */
    public static function from(array $details): array
    {
        $title = trim((string) ($details['title'] ?? $details['name'] ?? ''));
        $original = trim((string) ($details['original_title'] ?? $details['original_name'] ?? ''));

        $countries = collect($details['production_countries'] ?? [])
            ->pluck('name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->map(fn ($name) => self::COUNTRY_NAMES[$name] ?? $name)
            ->unique()
            ->join(', ');

        return [
            // Gleicht er dem Titel, waere er nur eine Doppelung
            'original_title' => $original !== '' && mb_strtolower($original) !== mb_strtolower($title) ? mb_substr($original, 0, 255) : null,
            'countries' => $countries !== '' ? mb_substr($countries, 0, 190) : null,
        ];
    }

    /**
     * Nur was beim Film noch fehlt: Werte aus DVD Profiler und von Hand
     * gepflegte bleiben stehen.
     *
     * @return array<string, string>
     */
    public static function missing(object $movie, array $details): array
    {
        return array_filter(
            self::from($details),
            fn ($value, $key) => $value !== null && blank($movie->{$key}),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
