<?php

namespace App\Support;

use App\Models\Movie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Die Teile eines Box-Sets: Reihenfolge und Bezeichnung ("Staffel 1",
 * "Disc 2 von 4"), soweit sie im Titel steht.
 */
class BoxsetParts
{
    /** @return Collection<int, array{movie: Movie, label: ?string}> */
    public static function of(Movie $box): Collection
    {
        $parts = $box->boxsetChildren->map(fn (Movie $movie) => [
            'movie' => $movie,
            'season' => self::number($movie->title, 'Staffel|Season'),
            'disc' => self::number($movie->title, 'Disc|Disk|DVD'),
        ]);

        // Staffeln und Discs nach ihrer Nummer, damit "Staffel 10" nicht vor
        // "Staffel 2" steht - aber nur, wenn alle Teile eine tragen
        foreach (['disc', 'season'] as $key) {
            if ($parts->every(fn ($part) => $part[$key] !== null)) {
                $parts = $parts->sortBy($key);
            }
        }

        $total = $parts->count();

        return $parts->values()->map(fn ($part) => [
            'movie' => $part['movie'],
            'label' => match (true) {
                $part['season'] !== null && $part['disc'] !== null => __('Season ').$part['season'].' · Disc '.$part['disc'],
                $part['season'] !== null => __('Season ').$part['season'],
                $part['disc'] !== null && $part['disc'] <= $total => __('Disc :number of :total', ['number' => $part['disc'], 'total' => $total]),
                $part['disc'] !== null => 'Disc '.$part['disc'],
                default => null,
            },
        ]);
    }

    /**
     * Fasst Treffer, die Teil eines sichtbaren Box-Sets sind, unter ihrer Box
     * zusammen.
     *
     * @return array{0: Collection<int, int>, 1: Collection<int, list<int>>}
     *         IDs fuer die Liste, Treffer je Box-ID
     */
    public static function group(Builder $query): array
    {
        $hits = (clone $query)->pluck('boxset_parent', 'id');

        $boxes = Movie::whereIntegerInRaw('id', $hits->filter()->unique()->values())
            ->where('in_collection', true)
            ->where('is_deleted', false)
            ->pluck('id');

        [$parts, $single] = $hits->partition(fn ($boxId) => $boxId !== null && $boxes->contains($boxId));

        return [
            $single->keys()->merge($boxes)->unique()->values(),
            $parts->keys()->groupBy(fn ($id) => $parts[$id])->map(fn ($ids) => $ids->all()),
        ];
    }

    /** Bezeichnung eines einzelnen Films in seinem Box-Set; ohne Angabe null. */
    public static function label(Movie $movie): ?string
    {
        return ($box = self::box($movie)) ? self::of($box)->first(fn ($part) => $part['movie']->id === $movie->id)['label'] ?? null : null;
    }

    /** Wie label(), bei Teilen ohne eigene Bezeichnung "Box-Set" statt "Film". */
    public static function badge(Movie $movie): ?string
    {
        return self::box($movie) ? self::label($movie) ?? 'Box-Set' : null;
    }

    /** Das Box-Set eines Films, sofern es in der Sammlung sichtbar ist. */
    public static function box(Movie $movie): ?Movie
    {
        $box = $movie->boxset_parent ? $movie->parentBoxset : null;

        return $box && ! $box->is_deleted && $box->in_collection ? $box : null;
    }

    /** "Staffel 3" oder "3. Staffel" => 3 */
    private static function number(string $title, string $words): ?int
    {
        return preg_match('/\b(?:'.$words.')\s*(\d{1,2})\b/iu', $title, $m) || preg_match('/\b(\d{1,2})\.\s*(?:'.$words.')\b/iu', $title, $m)
            ? (int) $m[1] : null;
    }
}
