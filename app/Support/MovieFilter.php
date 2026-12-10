<?php

namespace App\Support;

use App\Models\Studio;
use Illuminate\Http\Request;

/**
 * Filter der Filmliste in der Verwaltung.
 */
class MovieFilter
{
    public const FIELDS = ['type', 'genre', 'medium', 'studio', 'year_from', 'year_to', 'box'];

    public const BOX = ['sets' => 'Nur Box-Sets', 'parts' => 'Nur Teile von Box-Sets'];

    public static function value(Request $request, string $field): string
    {
        $value = $request->query($field);

        return is_string($value) ? trim($value) : '';
    }

    /** @return array<string, string> nur die gesetzten Filter */
    public static function active(Request $request): array
    {
        $values = array_combine(self::FIELDS, array_map(fn ($field) => self::value($request, $field), self::FIELDS));

        return array_filter($values, fn ($value) => $value !== '');
    }

    public static function apply($query, Request $request): void
    {
        foreach (self::active($request) as $field => $value) {
            match ($field) {
                'type' => $query->where('collection_type', $value),
                'genre' => self::genre($query, $value),
                'medium' => $query->where('tag', $value),
                'studio' => $query->whereHas('studios', fn ($s) => $s->where('name', $value)),
                'year_from' => $query->where('year', '>=', (int) $value),
                'year_to' => $query->where('year', '<=', (int) $value),
                'box' => match ($value) {
                    'sets' => $query->whereHas('boxsetChildren'),
                    'parts' => $query->whereNotNull('boxset_parent'),
                    default => null,
                },
            };
        }
    }

    /** @return array<string, array<string, string>> Feld => [Wert => Beschriftung] */
    public static function options($query): array
    {
        $values = fn (string $column) => (clone $query)->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->pluck($column);
        $genres = $values('genre')->flatMap(fn ($genre) => array_map('trim', explode(',', $genre)))
            ->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        $studios = Studio::whereIn('id', fn ($ids) => $ids->select('studio_id')->from('movie_studio')
            ->whereIn('movie_id', (clone $query)->select('id')))->orderBy('name')->pluck('name');
        $same = fn ($list) => $list->mapWithKeys(fn ($value) => [$value => $value])->all();

        return [
            'type' => $same($values('collection_type')),
            'genre' => $same($genres),
            'medium' => array_replace($same($values('tag')), array_intersect_key(BatchFields::MEDIA, $same($values('tag')))),
            'studio' => $same($studios),
            'box' => self::BOX,
        ];
    }

    /**
     * Genau dieses Genre in der Kommaliste: "Action" soll nicht auch
     * "Action & Adventure" treffen, sonst aendert eine Massenaenderung zu viel.
     */
    private static function genre($query, string $genre): void
    {
        $query->where(function ($w) use ($genre) {
            $w->where('genre', $genre)->orWhere('genre', 'like', $genre.',%');
            foreach ([',', ', '] as $comma) {
                $w->orWhere('genre', 'like', '%'.$comma.$genre)->orWhere('genre', 'like', '%'.$comma.$genre.',%');
            }
        });
    }
}
