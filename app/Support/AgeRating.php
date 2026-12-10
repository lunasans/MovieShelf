<?php

namespace App\Support;

use SimpleXMLElement;

/**
 * Altersfreigaben.
 *
 * Deutsche Freigaben (FSK) stehen allein als Alter in rating_age. Andere
 * behalten zusaetzlich ihre eigene Bezeichnung (rating_label, "PG-13") und
 * das Land (rating_country, ISO-Code). Umgerechnet wird nichts: "R" ist kein
 * FSK 16.
 */
class AgeRating
{
    public const FSK = [0, 6, 12, 16, 18];

    /** Laender nach ISO-Code, deutsch beschriftet */
    public const COUNTRIES = [
        'US' => 'USA', 'GB' => 'Großbritannien', 'AT' => 'Österreich', 'CH' => 'Schweiz', 'FR' => 'Frankreich',
        'NL' => 'Niederlande', 'BE' => 'Belgien', 'IT' => 'Italien', 'ES' => 'Spanien', 'PT' => 'Portugal',
        'DK' => 'Dänemark', 'SE' => 'Schweden', 'NO' => 'Norwegen', 'FI' => 'Finnland', 'IS' => 'Island',
        'PL' => 'Polen', 'CZ' => 'Tschechien', 'SK' => 'Slowakei', 'HU' => 'Ungarn', 'GR' => 'Griechenland',
        'TR' => 'Türkei', 'RU' => 'Russland', 'IL' => 'Israel', 'CA' => 'Kanada', 'MX' => 'Mexiko',
        'BR' => 'Brasilien', 'AR' => 'Argentinien', 'AU' => 'Australien', 'NZ' => 'Neuseeland', 'JP' => 'Japan',
        'KR' => 'Südkorea', 'CN' => 'China', 'HK' => 'Hongkong', 'TW' => 'Taiwan', 'SG' => 'Singapur',
        'MY' => 'Malaysia', 'TH' => 'Thailand', 'ID' => 'Indonesien', 'IN' => 'Indien', 'ZA' => 'Südafrika',
    ];

    /** Laendername der Ausgabe in DVD Profiler (ID_LocalityDesc) => ISO-Code */
    private const PROFILER_LOCALITIES = [
        'Germany' => 'DE', 'United States' => 'US', 'United Kingdom' => 'GB', 'Austria' => 'AT', 'Switzerland' => 'CH',
        'France' => 'FR', 'Netherlands' => 'NL', 'Belgium' => 'BE', 'Italy' => 'IT', 'Spain' => 'ES',
        'Portugal' => 'PT', 'Denmark' => 'DK', 'Sweden' => 'SE', 'Norway' => 'NO', 'Finland' => 'FI',
        'Iceland' => 'IS', 'Poland' => 'PL', 'Czech Republic' => 'CZ', 'Slovakia' => 'SK', 'Hungary' => 'HU',
        'Greece' => 'GR', 'Turkey' => 'TR', 'Former Soviet Union' => 'RU', 'Russia' => 'RU', 'Israel' => 'IL',
        'Canada' => 'CA', 'Canada (Quebec)' => 'CA', 'Mexico' => 'MX', 'Brazil' => 'BR', 'Argentina' => 'AR',
        'Australia' => 'AU', 'New Zealand' => 'NZ', 'Japan' => 'JP', 'South Korea' => 'KR', 'China' => 'CN',
        'Hong Kong' => 'HK', 'Taiwan' => 'TW', 'Singapore' => 'SG', 'Malaysia' => 'MY', 'Thailand' => 'TH',
        'Indonesia' => 'ID', 'India' => 'IN', 'South Africa' => 'ZA',
    ];

    /** Welche Freigabe von TMDb gilt, wenn es keine deutsche gibt */
    private const TMDB_FALLBACK = ['AT', 'CH', 'US', 'GB'];

    /** Mindestalter der Freigaben, die es nicht als Zahl im Namen tragen */
    private const AGES = ['G' => 0, 'R' => 17, 'TV-Y' => 0, 'TV-G' => 0, 'TV-MA' => 17, 'U' => 0];

    private const UNRATED = '/^(nr|ur|not rated|unrated|none|ungeprüft|keine angabe)$/iu';

    /** @return array{rating_age: ?int, rating_label: ?string, rating_country: ?string} */
    public static function fromProfiler(SimpleXMLElement $dvd): array
    {
        $label = trim((string) ($dvd->Rating ?? ''));
        $age = is_numeric((string) ($dvd->RatingAge ?? '')) ? (int) $dvd->RatingAge : null;
        $country = self::PROFILER_LOCALITIES[trim((string) ($dvd->ID_LocalityDesc ?? ''))] ?? null;

        if (preg_match(self::UNRATED, $label)) {
            return self::result(null);
        }

        $age = $age !== null && $age >= 0 && $age <= 21 ? $age : null;

        // Auch Ausgaben aus Oesterreich und der Schweiz tragen oft eine FSK-Freigabe
        $fsk = $label === '' || $country === 'DE' || stripos($label, 'FSK') === 0;

        return $fsk ? self::result($age) : self::result($age, $label, $country);
    }

    /**
     * Erst die deutsche Freigabe, sonst die der Nachbarlaender, dann USA und
     * Grossbritannien. Null, wenn TMDb keine davon kennt.
     *
     * @return array{rating_age: ?int, rating_label: ?string, rating_country: ?string}|null
     */
    public static function fromTmdb(array $details): ?array
    {
        $labels = self::tmdbLabels($details);

        if (isset($labels['DE']) && ($age = self::fsk($labels['DE'])) !== null) {
            return self::result($age);
        }

        foreach (self::TMDB_FALLBACK as $country) {
            if (isset($labels[$country]) && ! preg_match(self::UNRATED, $labels[$country])) {
                return self::result(self::age($labels[$country]), $labels[$country], $country);
            }
        }

        return null;
    }

    /** "PG-13 · USA"; fuer FSK-Freigaben und ohne Angabe null. */
    public static function text(?int $age, ?string $label, ?string $country): ?string
    {
        if (filled($label)) {
            return $label.(isset(self::COUNTRIES[$country]) ? ' · '.self::COUNTRIES[$country] : '');
        }

        // Alter ausserhalb der FSK-Stufen, dessen Herkunft nicht bekannt ist
        return $age !== null && ! in_array($age, self::FSK, true) ? 'ab '.$age : null;
    }

    /** @return array<string, string> ISO-Code => Freigabe */
    private static function tmdbLabels(array $details): array
    {
        $labels = [];

        // Filme
        foreach ($details['release_dates']['results'] ?? [] as $result) {
            $label = collect($result['release_dates'] ?? [])->pluck('certification')
                ->map(fn ($c) => trim((string) $c))->first(fn ($c) => $c !== '');

            if ($label !== null) {
                $labels[$result['iso_3166_1'] ?? ''] = $label;
            }
        }

        // Serien
        foreach ($details['content_ratings']['results'] ?? [] as $result) {
            if (($label = trim((string) ($result['rating'] ?? ''))) !== '') {
                $labels[$result['iso_3166_1'] ?? ''] ??= $label;
            }
        }

        return $labels;
    }

    private static function fsk(string $label): ?int
    {
        if (preg_match('/\d+/', $label, $m)) {
            return in_array((int) $m[0], self::FSK, true) ? (int) $m[0] : null;
        }

        return preg_match('/keine jugendfreigabe|spio|jk/i', $label) ? 18
            : (preg_match('/ohne|o\.\s*al/i', $label) ? 0 : null);
    }

    private static function age(string $label): ?int
    {
        return self::AGES[strtoupper($label)] ?? (preg_match('/\d+/', $label, $m) ? (int) $m[0] : null);
    }

    private static function result(?int $age, ?string $label = null, ?string $country = null): array
    {
        return [
            'rating_age' => $age,
            'rating_label' => $label === null ? null : mb_substr($label, 0, 30),
            'rating_country' => $label === null ? null : $country,
        ];
    }
}
