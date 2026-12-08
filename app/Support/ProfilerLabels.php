<?php

namespace App\Support;

/**
 * Deutsche Bezeichnungen fuer die englischen Werte aus dem DVD-Profiler-Export
 * und Aufbereitung von movies.profiler_details fuer die Detailansicht.
 * Unbekannte Werte werden unveraendert angezeigt.
 */
class ProfilerLabels
{
    private const LANGUAGES = [
        'English' => 'Englisch', 'German' => 'Deutsch', 'French' => 'Französisch', 'Spanish' => 'Spanisch',
        'Italian' => 'Italienisch', 'Turkish' => 'Türkisch', 'Dutch' => 'Niederländisch', 'Polish' => 'Polnisch',
        'Russian' => 'Russisch', 'Portuguese' => 'Portugiesisch', 'Swedish' => 'Schwedisch', 'Danish' => 'Dänisch',
        'Norwegian' => 'Norwegisch', 'Finnish' => 'Finnisch', 'Czech' => 'Tschechisch', 'Hungarian' => 'Ungarisch',
        'Greek' => 'Griechisch', 'Japanese' => 'Japanisch', 'Chinese' => 'Chinesisch', 'Mandarin' => 'Mandarin',
        'Cantonese' => 'Kantonesisch', 'Korean' => 'Koreanisch', 'Arabic' => 'Arabisch', 'Hebrew' => 'Hebräisch',
        'Hindi' => 'Hindi', 'Icelandic' => 'Isländisch', 'Croatian' => 'Kroatisch', 'Romanian' => 'Rumänisch',
        'Bulgarian' => 'Bulgarisch', 'Slovenian' => 'Slowenisch', 'Slovak' => 'Slowakisch', 'Serbian' => 'Serbisch',
        'Ukrainian' => 'Ukrainisch', 'Thai' => 'Thailändisch', 'Estonian' => 'Estnisch', 'Latvian' => 'Lettisch',
        'Lithuanian' => 'Litauisch', 'Commentary' => 'Kommentar', 'Music Only' => 'Nur Musik', 'Other' => 'Sonstige',
    ];

    private const COUNTRIES = [
        'United States' => 'USA', 'United Kingdom' => 'Großbritannien', 'Germany' => 'Deutschland',
        'France' => 'Frankreich', 'Italy' => 'Italien', 'Spain' => 'Spanien', 'Canada' => 'Kanada',
        'Japan' => 'Japan', 'Australia' => 'Australien', 'Austria' => 'Österreich', 'Switzerland' => 'Schweiz',
        'Netherlands' => 'Niederlande', 'Belgium' => 'Belgien', 'Denmark' => 'Dänemark', 'Sweden' => 'Schweden',
        'Norway' => 'Norwegen', 'Finland' => 'Finnland', 'Ireland' => 'Irland', 'New Zealand' => 'Neuseeland',
        'China' => 'China', 'Hong Kong' => 'Hongkong', 'South Korea' => 'Südkorea', 'India' => 'Indien',
        'Mexico' => 'Mexiko', 'Brazil' => 'Brasilien', 'Russia' => 'Russland', 'Poland' => 'Polen',
        'Czech Republic' => 'Tschechien', 'Hungary' => 'Ungarn', 'South Africa' => 'Südafrika',
    ];

    private const FEATURES = [
        'SceneAccess' => 'Szenenauswahl', 'Commentary' => 'Audiokommentar', 'Trailer' => 'Trailer',
        'PhotoGallery' => 'Bildergalerie', 'DeletedScenes' => 'Entfallene Szenen', 'MakingOf' => 'Making-of',
        'ProductionNotes' => 'Produktionsnotizen', 'Game' => 'Spiel', 'DVDROMContent' => 'DVD-ROM-Inhalte',
        'MultiAngle' => 'Mehrere Kamerawinkel', 'MusicVideos' => 'Musikvideos', 'Interviews' => 'Interviews',
        'StoryboardComparisons' => 'Storyboard-Vergleiche', 'Outtakes' => 'Outtakes',
        'ClosedCaptioned' => 'Untertitel für Hörgeschädigte', 'THXCertified' => 'THX-zertifiziert',
        'PIP' => 'Bild-in-Bild', 'BDLive' => 'BD-Live', 'BonusTrailers' => 'Weitere Trailer',
        'DigitalCopy' => 'Digitale Kopie', 'DBOX' => 'D-BOX', 'CineChat' => 'CineChat',
        'PlayAll' => 'Alle abspielen', 'MovieIQ' => 'MovieIQ',
    ];

    /** Reihenfolge und Namen der Crew-Abteilungen */
    public const CREW_TYPES = [
        'Direction' => 'Regie', 'Writing' => 'Drehbuch', 'Production' => 'Produktion',
        'Cinematography' => 'Kamera', 'Film Editing' => 'Schnitt', 'Music' => 'Musik',
        'Sound' => 'Ton', 'Art' => 'Ausstattung & Effekte', 'Other' => 'Sonstige',
    ];

    private const JOBS = [
        'Director' => 'Regie', 'Writer' => 'Drehbuch', 'Screenwriter' => 'Drehbuch', 'Original Material By' => 'Vorlage',
        'Producer' => 'Produzent', 'Executive Producer' => 'Ausführender Produzent', 'Co-Producer' => 'Koproduzent',
        'Associate Producer' => 'Mitproduzent', 'Director of Photography' => 'Kamera', 'Cinematographer' => 'Kamera',
        'Film Editor' => 'Schnitt', 'Editor' => 'Schnitt', 'Composer' => 'Musik', 'Song Writer' => 'Songs',
        'Production Sound Mixer' => 'Originalton', 'Sound Designer' => 'Sounddesign',
        'Sound Re-Recording Mixer' => 'Tonmischung', 'Supervising Sound Editor' => 'Tonschnitt',
        'Costume Designer' => 'Kostüme', 'Visual Effects' => 'Visuelle Effekte', 'Production Designer' => 'Szenenbild',
        'Art Director' => 'Art Director', 'Make-up Artist' => 'Maske', 'Special Effects' => 'Spezialeffekte',
        'Set Decorator' => 'Set-Dekoration', 'Casting' => 'Casting',
    ];

    private const EVENTS = ['Watched' => 'Gesehen', 'Borrowed' => 'Ausgeliehen', 'Returned' => 'Zurückgegeben'];

    private const COLORS = ['color' => 'Farbe', 'bw' => 'Schwarzweiß', 'colorized' => 'Nachkoloriert', 'mixed' => 'Farbe und Schwarzweiß'];

    private const DIMENSIONS = ['2d' => '2D', '3d_anaglyph' => '3D (Anaglyph)', '3d_bluray' => '3D Blu-ray'];

    private const REVIEW = ['film' => 'Film', 'video' => 'Bild', 'audio' => 'Ton', 'extras' => 'Extras'];

    public static function language(string $value): string
    {
        return self::LANGUAGES[$value] ?? $value;
    }

    public static function countries(?string $list): ?string
    {
        if (blank($list)) {
            return null;
        }

        return collect(explode(',', $list))->map(fn ($c) => trim($c))->filter()
            ->map(fn ($c) => self::COUNTRIES[$c] ?? $c)->join(', ');
    }

    public static function job(?string $value): ?string
    {
        return $value === null ? null : (self::JOBS[$value] ?? $value);
    }

    /** "2,35:1 · 16:9 anamorph · Letterbox · PAL · Farbe · 2D" */
    public static function video(?array $video): ?string
    {
        if (! $video) {
            return null;
        }

        $parts = [];
        if (isset($video['aspect_ratio'])) {
            $parts[] = str_replace('.', ',', $video['aspect_ratio']).':1';
        }
        if (! empty($video['anamorphic'])) {
            $parts[] = '16:9 anamorph';
        }
        foreach (['letterbox' => 'Letterbox', 'pan_scan' => 'Pan & Scan', 'full_frame' => 'Vollbild'] as $key => $label) {
            if (! empty($video[$key])) {
                $parts[] = $label;
            }
        }
        if (isset($video['standard'])) {
            $parts[] = $video['standard'];
        }
        foreach ($video['colors'] ?? [] as $c) {
            $parts[] = self::COLORS[$c] ?? $c;
        }
        // 2D ist der Normalfall und wird nur zusammen mit 3D genannt.
        $dims = $video['dimensions'] ?? [];
        if (array_diff($dims, ['2d'])) {
            foreach ($dims as $d) {
                $parts[] = self::DIMENSIONS[$d] ?? $d;
            }
        }

        return $parts ? implode(' · ', $parts) : null;
    }

    /** Je Tonspur eine Zeile: "Deutsch – DTS 5.1" */
    public static function audio(?array $tracks): array
    {
        return collect($tracks ?? [])->map(function ($t) {
            $tech = trim(($t['format'] ?? '').' '.($t['channels'] ?? ''));

            return trim(self::language($t['content'] ?? '').($tech !== '' ? ' – '.$tech : ''), ' –');
        })->filter()->values()->all();
    }

    public static function subtitles(?array $subs): ?string
    {
        return $subs ? collect($subs)->map(fn ($s) => self::language($s))->join(', ') : null;
    }

    public static function features(?array $features): array
    {
        $list = collect($features['list'] ?? [])->map(fn ($k) => self::FEATURES[$k] ?? $k)->all();
        if (! empty($features['other'])) {
            $list[] = $features['other'];
        }

        return $list;
    }

    /** Je Disc eine Zeile, nur wenn es mehr als eine gibt oder eine Beschreibung. */
    public static function discs(?array $discs): array
    {
        $discs = $discs ?? [];

        return collect($discs)->map(function ($d, $i) use ($discs) {
            $text = collect([$d['description'] ?? null, $d['description_b'] ?? null])->filter()->join(' / ');
            $flags = collect([! empty($d['dual_sided']) ? 'zweiseitig' : null, ! empty($d['dual_layered']) ? 'Dual Layer' : null])->filter()->join(', ');
            $line = (count($discs) > 1 ? 'Disc '.($i + 1).($text !== '' ? ': ' : '') : '').$text;

            return trim($line.($flags !== '' ? ' ('.$flags.')' : ''));
        })->filter()->values()->all();
    }

    /** "Film 8 · Bild 7 · Ton 9 · Extras 6" (je von 10) */
    public static function review(?array $review): ?string
    {
        if (! $review) {
            return null;
        }

        return collect(self::REVIEW)->filter(fn ($l, $k) => isset($review[$k]))
            ->map(fn ($l, $k) => $l.' '.$review[$k])->join(' · ').' (von 10)';
    }

    /** Je Ereignis eine Zeile: "Gesehen am 12.03.2020 mit Anna – Notiz" */
    public static function events(?array $events): array
    {
        return collect($events ?? [])->map(function ($e) {
            $line = self::EVENTS[$e['type']] ?? $e['type'];
            if (isset($e['date'])) {
                $line .= ' am '.date('d.m.Y', strtotime($e['date']));
            }
            if (isset($e['with'])) {
                $line .= ($e['type'] === 'Watched' ? ' mit ' : ': ').$e['with'];
            }

            return $line.(isset($e['note']) ? ' – '.$e['note'] : '');
        })->all();
    }

    public static function loan(?array $loan): ?string
    {
        if (empty($loan['loaned'])) {
            return null;
        }
        $text = isset($loan['to']) ? 'an '.$loan['to'] : 'Ja';

        return $text.(isset($loan['due']) ? ', zurück bis '.date('d.m.Y', strtotime($loan['due'])) : '');
    }

    /**
     * Crew nach Abteilung in fester Reihenfolge.
     *
     * @return array<string, list<array{name: string, job: ?string, credited_as: ?string, group: ?string}>>
     */
    public static function crew(?array $crew): array
    {
        $grouped = collect($crew ?? [])->groupBy(fn ($c) => $c['type'] ?? 'Other');

        return collect(self::CREW_TYPES)
            ->mapWithKeys(fn ($label, $type) => [$label => $grouped->get($type)])
            ->union($grouped->except(array_keys(self::CREW_TYPES))->mapWithKeys(fn ($rows, $type) => [$type => $rows]))
            ->filter()
            ->map(fn ($rows) => $rows->map(fn ($c) => [
                'name' => $c['name'],
                'job' => self::job($c['job'] ?? null),
                'credited_as' => $c['credited_as'] ?? null,
                'group' => $c['group'] ?? null,
            ])->values()->all())
            ->all();
    }
}
