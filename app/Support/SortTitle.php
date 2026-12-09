<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Leitet den Sortiertitel aus dem Titel ab: "Der Pate" -> "Pate, Der".
 */
class SortTitle
{
    private const ARTICLES = 'Der|Die|Das|Ein|Eine|The|A';

    /** Englische Titel, in denen "Die" kein Artikel ist (to die). */
    private const NOT_AN_ARTICLE = '/^Die (Hard|Another|Alone|Fast|Again|Trying|Monster)\b/i';

    /** Null, wenn der Titel nicht mit einem Artikel beginnt. */
    public static function derive(?string $title): ?string
    {
        $title = trim((string) $title);

        if (preg_match(self::NOT_AN_ARTICLE, $title) || ! preg_match('/^('.self::ARTICLES.')\s+(\S.*)$/iu', $title, $m)) {
            return null;
        }

        return mb_substr($m[2].', '.$m[1], 0, 255);
    }

    /**
     * Traegt fehlende Sortiertitel nach; vorhandene bleiben unberuehrt.
     *
     * @return int Anzahl der ergaenzten Filme
     */
    public static function backfill(): int
    {
        $count = 0;

        DB::table('movies')
            ->where(fn ($w) => $w->whereNull('sort_title')->orWhere('sort_title', ''))
            ->select('id', 'title')
            ->chunkById(500, function ($movies) use (&$count) {
                foreach ($movies as $movie) {
                    if (($sort = self::derive($movie->title)) !== null) {
                        $count += DB::table('movies')->where('id', $movie->id)->update(['sort_title' => $sort]);
                    }
                }
            });

        return $count;
    }
}
