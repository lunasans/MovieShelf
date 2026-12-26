<?php

namespace App\Models;

use App\Models\Concerns\ResolvesMediaUrls;
use App\Support\SortTitle;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Movie extends Model
{
    use HasFactory;
    use ResolvesMediaUrls;

    protected $fillable = [
        'id',
        'collection_no',
        'dvdprofiler_id',
        'title',
        'year',
        'rating',
        'genre',
        'cover_id',
        'backdrop_id',
        'collection_type',
        'runtime',
        'rating_age',
        'rating_label',
        'rating_country',
        'overview',
        'director',
        'trailer_url',
        'boxset_parent',
        'user_id',
        'is_deleted',
        'deleted_at',
        'view_count',
        'tag',
        'tmdb_id',
        'tmdb_type',
        'tmdb_json',
        'in_collection',
        'edition',
        'region_code',
        'disc_location',
        'purchase_date',
        'purchase_price',
        'purchase_currency',
        'purchase_place',
        'purchase_place_url',
        'upc',
        'case_type',
        'srp',
        'srp_currency',
        'count_as',
        'received_as_gift',
        'gift_from',
        'media_company',
        'condition',
        'original_title',
        'sort_title',
        'countries',
        'release_date',
        'notes',
        'profiler_details',
        'created_at',
        'updated_at',
    ];

    protected $appends = [
        'cover_url',
        'backdrop_url',
    ];

    protected $casts = [
        'is_deleted' => 'boolean',
        'deleted_at' => 'datetime',
        'year' => 'integer',
        'runtime' => 'integer',
        'rating_age' => 'integer',
        'view_count' => 'integer',
        'tmdb_json' => 'array',
        'in_collection' => 'boolean',
        'purchase_date' => 'date',
        'purchase_price' => 'decimal:2',
        'srp' => 'decimal:2',
        'count_as' => 'integer',
        'received_as_gift' => 'boolean',
        'release_date' => 'date',
        'profiler_details' => 'array',
    ];

    /** Filme ohne Trailer-Link, egal ob mit oder ohne TMDb-Anbindung. */
    public function scopeWithoutTrailer($query)
    {
        return $query->where(fn ($q) => $q->whereNull('trailer_url')->orWhere('trailer_url', ''));
    }

    /**
     * Filme, fuer die kein Cover angezeigt werden kann. Eine gesetzte cover_id
     * sagt darueber nichts: der DVD-Profiler-Import traegt sie immer ein, auch
     * ohne Bilddatei. Deshalb entscheidet dieselbe Aufloesung wie in der Anzeige.
     */
    public function scopeWithoutCover($query)
    {
        $columns = ['id', 'cover_id', 'boxset_parent'];

        $ids = (clone $query)->select($columns)
            ->with(['boxsetChildren' => fn ($q) => $q->select($columns)])
            ->get()
            ->filter(fn (Movie $movie) => ! $movie->cover_url)
            ->modelKeys();

        return $query->whereIntegerInRaw('id', $ids);
    }

    /**
     * Nur Filme. Diskriminator ist collection_type ('Film' | 'Serie') —
     * tmdb_type ist reine TMDb-Metainfo und fehlt z. B. bei Serien, die
     * über den Desktop-Sync angelegt wurden.
     */
    public function scopeMoviesOnly($query)
    {
        return $query->where(function ($w) {
            $w->where('collection_type', '!=', 'Serie')->orWhereNull('collection_type');
        });
    }

    /** Nur Serien (collection_type = 'Serie'). */
    public function scopeSeriesOnly($query)
    {
        return $query->where('collection_type', 'Serie');
    }

    /**
     * Wann ein Titel in die Sammlung kam. Der DVD-Profiler-Export kennt kein
     * eigenes Hinzufuegedatum, importierte Titel zaehlen deshalb ab dem
     * Kaufdatum - sonst haetten nach einem Import alle denselben Zeitpunkt.
     */
    public const ADDED_AT = 'CASE WHEN dvdprofiler_id IS NOT NULL AND purchase_date IS NOT NULL THEN purchase_date ELSE created_at END';

    /** Zuletzt hinzugefuegte Titel zuerst, siehe ADDED_AT. */
    public function scopeLatestAdded($query)
    {
        return $query->orderByRaw(self::ADDED_AT.' DESC')->orderByDesc('id');
    }

    /** Spalten, in denen die Suche nach Text sucht. */
    private const SEARCH_COLUMNS = [
        'title', 'original_title', 'genre', 'director', 'tag', 'edition', 'case_type',
        'media_company', 'purchase_place', 'disc_location', 'upc',
    ];

    /**
     * Suche der Uebersichten.
     *
     * - "#382": genau die Sammlungsnummer
     * - "4 012345 678901": Strichcode (EAN/UPC), Trennzeichen egal
     * - sonst: jedes Wort muss in irgendeinem Feld vorkommen, "Horizon
     *   Paramount" findet also den Film ueber Titel und Studio. Kurze
     *   Zahlen treffen keine Strichcodes, sonst faende "24" fast alles.
     *
     * $private nur fuer angemeldete Nutzer: dann zaehlt auch der Schenkende.
     * Gaeste sehen diesen Namen nicht und duerfen ihn auch nicht ueber die
     * Suche erraten koennen.
     */
    public function scopeSearch($query, ?string $term, bool $private = false)
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        if (preg_match('/^#\s*(\d{1,9})$/', $term, $m)) {
            return $query->where($this->qualifyColumn('collection_no'), (int) $m[1]);
        }

        $digits = preg_replace('/[\s-]+/', '', $term);
        if (preg_match('/^(?=0*[1-9])\d{8,14}$/', $digits)) {
            return $query->where(function ($w) use ($digits, $term, $private) {
                // Fuehrende Nullen sind beim Scannen mal da, mal nicht (UPC-A/EAN-13)
                $w->whereRaw("REPLACE(REPLACE(upc, '-', ''), ' ', '') LIKE ?", ['%'.ltrim($digits, '0')])
                    ->orWhere(fn ($t) => $this->applySearchWords($t, $term, $private));
            });
        }

        return $query->where(fn ($w) => $this->applySearchWords($w, $term, $private));
    }

    /** Jedes Wort muss in mindestens einem der durchsuchten Felder vorkommen. */
    private function applySearchWords($query, string $term, bool $private): void
    {
        $columns = $private ? [...self::SEARCH_COLUMNS, 'gift_from'] : self::SEARCH_COLUMNS;

        // Deckel, damit eine ueberlange Eingabe keine Riesenabfrage baut
        foreach (array_slice(preg_split('/\s+/u', $term), 0, 8) as $word) {
            $like = '%'.$word.'%';
            $fields = preg_match('/^\d{1,5}$/', $word) ? array_diff($columns, ['upc']) : $columns;

            $query->where(function ($w) use ($fields, $like) {
                foreach ($fields as $column) {
                    $w->orWhere($column, 'like', $like);
                }

                $w->orWhereHas('studios', fn ($s) => $s->where('name', 'like', $like))
                    ->orWhereHas('actors', fn ($a) => $a->where(
                        fn ($n) => $n->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ));
            });
        }
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function parentBoxset()
    {
        return $this->belongsTo(Movie::class, 'boxset_parent');
    }

    /**
     * Was in Zaehlungen nach Typ einen Eintrag ergibt: von Film-Boxen die
     * einzelnen Filme, eine Serien-Box dagegen als eine Serie.
     */
    public function scopeCountable($query)
    {
        return $query->where(fn ($q) => $q
            ->where(fn ($film) => $film->moviesOnly()->whereDoesntHave('boxsetChildren'))
            ->orWhere(fn ($series) => $series->seriesOnly()->whereDoesntHave('parentBoxset', fn ($box) => $box
                ->seriesOnly()->where('in_collection', true)->where('is_deleted', false))));
    }

    public function boxsetChildren()
    {
        return $this->hasMany(Movie::class, 'boxset_parent')
            ->where('in_collection', true)
            ->where('is_deleted', false)
            ->orderBy('year')
            ->orderBy('title');
    }

    public function actors()
    {
        return $this->belongsToMany(Actor::class, 'film_actor', 'film_id', 'actor_id')
            ->withPivot(['role', 'is_main_role', 'sort_order']);
    }

    public function studios()
    {
        return $this->belongsToMany(Studio::class, 'movie_studio')
            ->withPivot('sort_order')
            ->orderBy('movie_studio.sort_order');
    }

    public function seasons()
    {
        return $this->hasMany(Season::class);
    }

    public function watchedByUsers()
    {
        return $this->belongsToMany(User::class, 'movie_user_watched');
    }

    /**
     * Die abgegebenen Sternbewertungen zu diesem Titel.
     *
     * Wird im Export auf den angemeldeten Nutzer gefiltert eager geladen —
     * ohne diese Relation liesse sich seine eigene Bewertung nur mit einer
     * Abfrage je Film holen.
     */
    public function userRatings()
    {
        return $this->hasMany(UserRating::class);
    }

    /**
     * Gilt dieser Titel für den Benutzer als gesehen?
     *
     * Bei einem Boxset wird der Stand aus den enthaltenen Filmen abgeleitet:
     * ein Boxset schaut niemand, man schaut die Filme darin. Ohne diese
     * Ableitung steht eine Sammlung für immer als ungesehen da, auch wenn
     * längst jeder Teil geschaut ist — die Hülle bekommt nie eine eigene
     * Markierung, weil es an ihr nichts zu schauen gibt.
     *
     * Abgeleitet wird streng: erst wenn wirklich jeder Teil gesehen ist. Ein
     * halb geschautes Boxset als "gesehen" auszuweisen wäre die unangenehmere
     * Unwahrheit.
     *
     * Der eigene Pivot-Eintrag der Hülle bleibt dabei außen vor. Er stünde
     * sonst als zweite Wahrheit neben dieser Ableitung, und man sähe der
     * Anzeige nicht mehr an, welche gerade gilt.
     */
    public function isWatchedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $children = $this->relationLoaded('boxsetChildren')
            ? $this->boxsetChildren
            : $this->boxsetChildren()->get();

        if ($children->isEmpty()) {
            return $this->watchedByUsers()->where('users.id', $user->id)->exists();
        }

        $gesehen = DB::table('movie_user_watched')
            ->where('user_id', $user->id)
            ->whereIn('movie_id', $children->pluck('id'))
            ->count();

        return $gesehen === $children->count();
    }

    /**
     * "Gesehen" für einen Benutzer setzen und den Abgleich davon in Kenntnis
     * setzen.
     *
     * Das `touch()` ist der eigentliche Punkt dieser Methode. Die Markierung
     * lebt in `movie_user_watched`; ein reines `attach()`/`detach()` lässt
     * `movies.updated_at` unberührt. Der Delta-Export filtert aber genau
     * darauf — ein geänderter Gesehen-Stand fiel deshalb aus jedem
     * Delta-Abgleich heraus und erreichte Desktop- und Android-App nie. Nur
     * ein Voll-Abgleich brachte ihn mit.
     *
     * Bei einem Boxset wirkt das Setzen auf die enthaltenen Filme: sein Stand
     * wird aus ihnen abgeleitet (siehe [isWatchedBy]), ihn selbst zu markieren
     * bliebe wirkungslos.
     *
     * @return bool der Stand, der danach gilt.
     */
    public function setWatchedFor(User $user, bool $watched): bool
    {
        $children = $this->boxsetChildren()->get();
        $targets = $children->isNotEmpty() ? $children : collect([$this]);

        $watched
            ? $user->watchedMovies()->syncWithoutDetaching($targets->pluck('id'))
            : $user->watchedMovies()->detach($targets->pluck('id'));

        // Ohne diesen Anstoß bliebe die Änderung für den Abgleich unsichtbar.
        self::whereIn('id', $targets->pluck('id'))->update(['updated_at' => now()]);

        return $watched;
    }

    public function lists()
    {
        return $this->morphToMany(MovieList::class, 'item', 'list_items', 'item_id', 'list_id')
            ->withPivot('added_at');
    }

    /**
     * Alle Waehrungen, die DVD Profiler standardmaessig kennt (ISO-Code =>
     * Name), haeufige zuerst. Das Formular bietet sie an; der Import
     * uebernimmt auch andere dreistellige Codes.
     */
    public const CURRENCY_NAMES = [
        'EUR' => 'Euro', 'USD' => 'US-Dollar', 'GBP' => 'Britisches Pfund', 'CHF' => 'Schweizer Franken',
        'JPY' => 'Yen', 'ARS' => 'Argentinischer Peso', 'AUD' => 'Australischer Dollar', 'BRL' => 'Real',
        'BTC' => 'Bitcoin', 'CAD' => 'Kanadischer Dollar', 'CLP' => 'Chilenischer Peso', 'CNY' => 'Renminbi',
        'CZK' => 'Tschechische Krone', 'DKK' => 'Dänische Krone', 'EEK' => 'Estnische Krone',
        'HKD' => 'Hongkong-Dollar', 'HUF' => 'Forint', 'IDR' => 'Rupiah', 'ILS' => 'Schekel',
        'INR' => 'Indische Rupie', 'ISK' => 'Isländische Krone', 'KRW' => 'Won', 'MXN' => 'Mexikanischer Peso',
        'MYR' => 'Ringgit', 'NOK' => 'Norwegische Krone', 'NZD' => 'Neuseeland-Dollar', 'PHP' => 'Philippinischer Peso',
        'PLN' => 'Złoty', 'RON' => 'Rumänischer Leu', 'RUB' => 'Rubel', 'SEK' => 'Schwedische Krone',
        'SGD' => 'Singapur-Dollar', 'SKK' => 'Slowakische Krone', 'THB' => 'Baht', 'TRL' => 'Türkische Lira (alt)',
        'TWD' => 'Taiwan-Dollar', 'VND' => 'Dong', 'ZAR' => 'Rand',
    ];

    /** Eindeutige Waehrungszeichen; alle anderen Waehrungen zeigen ihren Code ("29,99 CAD"). */
    public const CURRENCIES = ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF', 'JPY' => '¥'];

    /** Waehrungen ohne Nachkommastellen in der Anzeige ("1.500 ¥" statt "1.500,00 ¥"). */
    private const ZERO_DECIMALS = ['JPY', 'KRW', 'VND', 'IDR', 'CLP', 'ISK', 'TRL'];

    protected static function booted(): void
    {
        // Sortiertitel selbst ableiten, solange keiner gepflegt ist. Ein
        // abgeleiteter zieht mit, wenn sich der Titel aendert.
        static::saving(function (Movie $movie) {
            if ($movie->exists && ! array_key_exists('sort_title', $movie->getAttributes())) {
                return; // nur teilweise geladen
            }

            $derived = filled($movie->sort_title)
                && $movie->isDirty('title')
                && ! $movie->isDirty('sort_title')
                && $movie->sort_title === SortTitle::derive($movie->getOriginal('title'));

            if (blank($movie->sort_title) || $derived) {
                $movie->sort_title = SortTitle::derive($movie->title);
            }
        });
    }

    /** Kaufpreis mit Waehrungszeichen, z.B. "19,99 €" oder "24,99 $"; ohne Preis null. */
    public function formattedPurchasePrice(): ?string
    {
        return self::formatMoney($this->purchase_price, $this->purchase_currency);
    }

    /** Auslaendische Altersfreigabe ("PG-13 · USA"); bei FSK oder ohne Angabe null. */
    public function ageRatingText(): ?string
    {
        return \App\Support\AgeRating::text($this->rating_age, $this->rating_label, $this->rating_country);
    }

    /** Nur Filme mit deutscher Altersfreigabe. */
    public function scopeWithFsk($query)
    {
        return $query->whereIn('rating_age', \App\Support\AgeRating::FSK)->whereNull('rating_label');
    }

    /** Alle uebrigen Altersfreigaben: auslaendische oder ohne bekannte Herkunft. */
    public function scopeWithForeignRating($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('rating_label')
            ->orWhere(fn ($age) => $age->whereNotNull('rating_age')->whereNotIn('rating_age', \App\Support\AgeRating::FSK)));
    }

    /**
     * Filme je auslaendischer Freigabe, nach Land sortiert.
     *
     * @return \Illuminate\Support\Collection<string, int> "PG-13 · USA" => Anzahl
     */
    public static function foreignRatingCounts($query): \Illuminate\Support\Collection
    {
        return $query->withForeignRating()
            ->select('rating_age', 'rating_label', 'rating_country', DB::raw('count(*) as count'))
            ->groupBy('rating_age', 'rating_label', 'rating_country')
            ->orderBy('rating_country')->orderBy('rating_age')->orderBy('rating_label')
            ->get()
            ->groupBy(fn (Movie $movie) => $movie->ageRatingText())
            ->map(fn ($group) => (int) $group->sum('count'));
    }

    /** Unverbindliche Preisempfehlung (DVD Profiler: SRP), formatiert wie der Kaufpreis. */
    public function formattedSrp(): ?string
    {
        return self::formatMoney($this->srp, $this->srp_currency);
    }

    /** Betrag mit Waehrungszeichen; ohne Waehrung gilt Euro, ohne Betrag null. */
    public static function formatMoney($amount, ?string $currency): ?string
    {
        if ($amount === null) {
            return null;
        }

        $code = $currency ?: 'EUR';

        $decimals = in_array($code, self::ZERO_DECIMALS, true) ? 0 : 2;

        return number_format((float) $amount, $decimals, ',', '.').' '.(self::CURRENCIES[$code] ?? $code);
    }

    /** Website des Kauforts nur, wenn es eine http(s)-Adresse ist (kein javascript: o.ae.). */
    public function purchasePlaceLink(): ?string
    {
        $url = trim((string) $this->purchase_place_url);

        return preg_match('#^https?://[^\s]+$#i', $url) ? $url : null;
    }

    public function getCoverUrlAttribute()
    {
        $url = $this->resolveImageUrl($this->cover_id, 'cover');

        if (! $url && $this->boxsetChildren->count() > 0) {
            $firstChild = $this->boxsetChildren->first();

            return $firstChild ? $firstChild->cover_url : null;
        }

        return $url;
    }

    /**
     * Rueckseite des Covers. DVD Profiler legt sie neben die Vorderseite
     * ("…f.jpg" / "…b.jpg"); TMDb kennt keine.
     */
    public function getBackCoverUrlAttribute(): ?string
    {
        $id = (string) $this->cover_id;
        if ($id === '' || str_starts_with($id, 'http') || str_starts_with($id, 'tmdb_')) {
            return null;
        }

        $disk = Storage::disk('public');
        $candidates = str_contains($id, '/')
            ? [preg_replace('/f(\.[a-z]+)$/i', 'b$1', $id)]
            : array_merge(...array_map(fn ($ext) => ["covers/{$id}b{$ext}", "cover/{$id}b{$ext}"], ['.jpg', '.JPG', '.jpeg', '.png', '.webp']));

        foreach ($candidates as $path) {
            if ($path !== $id && $disk->exists($path)) {
                return '/media/'.$path;
            }
        }

        return null;
    }

    public function getBackdropUrlAttribute()
    {
        // Die Rueckseite des Covers (…b.jpg) ist kein Hintergrundbild mehr: sie
        // steht als eigenes Cover neben der Vorderseite (siehe back_cover_url).
        $url = $this->resolveImageUrl($this->backdrop_id, 'backdrop');

        // Fallback for boxsets
        if (! $url && $this->boxsetChildren->count() > 0) {
            $firstChild = $this->boxsetChildren->first();

            return $firstChild ? $firstChild->backdrop_url : null;
        }

        return $url;
    }

    /**
     * Resolve image URL from ID and type.
     */
    protected function resolveImageUrl($id, $type)
    {
        if (! $id) {
            return null;
        }

        $url = null;
        $disk = Storage::disk('public');

        // Check for absolute URLs
        if (str_starts_with($id, 'http')) {
            return $id;
        }

        // 1. Check if the ID itself exists locally as a file.
        // This handles cases like 'tmdb_xyz.jpg' or 'cover/tmdb_xyz.jpg' stored locally.
        if ($disk->exists($id)) {
            return '/media/' . $id;
        }

        // Rohe TMDb-Referenzen (tmdb_… oder /pfad) werden NICHT direkt von
        // image.tmdb.org geladen (kein Hotlink). Ist das Bild nicht lokal
        // vorhanden, gibt es einen Platzhalter (null).
        if (str_starts_with($id, 'tmdb_') || str_starts_with($id, '/')) {
            return null;
        }

        // 4. Modern approach: ID is a path (e.g. covers/abc.jpg)
        if (str_contains($id, '/') && str_contains($id, '.')) {
            if ($disk->exists($id)) {
                return '/media/' . $id;
            }
        }

        // 5. Legacy: Use the structured legacy path with fallback extensions
        if (($legacyUrl = $this->resolveLegacyStorageUrl($id, $type)) !== null) {
            return $legacyUrl;
        }

        return null;
    }

    protected function resolveLegacyStorageUrl($id, $type)
    {
        $disk = Storage::disk('public');

        // Check both singular and plural versions for flexibility (e.g. cover vs covers)
        $folders = ($type === 'cover') ? ['covers', 'cover'] : ['backdrops', 'backdrop'];
        $suffix = ($type === 'cover') ? 'f' : '';

        foreach ($folders as $folder) {
            // Try standard extension first
            $path = "$folder/$id$suffix.jpg";

            if ($disk->exists($path)) {
                return '/media/' . $path;
            }

            // Fallback extensions
            $extensions = ['.JPG', '.jpeg', '.JPEG', '.png', '.PNG', '.webp'];
            foreach ($extensions as $ext) {
                $fallbackPath = "$folder/$id$suffix$ext";
                if ($disk->exists($fallbackPath)) {
                    return '/media/' . $fallbackPath;
                }
            }

            // Try without suffix as a last resort
            if ($suffix !== '' && $disk->exists("$folder/$id.jpg")) {
                return '/media/' . "$folder/$id.jpg";
            }
        }

        return null;
    }
}
