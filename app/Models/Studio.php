<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Studio / Produktionsfirma, einem Titel ueber movie_studio zugeordnet. */
class Studio extends Model
{
    protected $fillable = ['name'];

    public function movies()
    {
        return $this->belongsToMany(Movie::class, 'movie_studio')->withPivot('sort_order');
    }

    /**
     * Setzt die Studios eines Titels auf genau diese Namen, in dieser
     * Reihenfolge. Leere und doppelte Namen fallen weg; unbekannte Studios
     * werden angelegt.
     *
     * @param  iterable<string>  $names
     */
    public static function syncFor(Movie $movie, iterable $names): void
    {
        $names = Collection::make($names)
            ->map(fn ($n) => mb_substr(trim((string) $n), 0, 190))
            ->filter()
            ->unique(fn ($n) => mb_strtolower($n))
            ->values();

        $sync = [];
        foreach ($names as $i => $name) {
            $studio = static::firstOrCreate(['name' => $name]);
            $sync[$studio->id] = ['sort_order' => $i];
        }

        $movie->studios()->sync($sync);
    }
}
