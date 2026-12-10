<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Actor;
use App\Models\Movie;
use App\Models\Studio;
use App\Services\TmdbService;
use App\Support\MovieFilter;
use App\Support\MovieSort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MovieController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Movie::query();

        // Gesperrte Filme sind fuer den Betrieb geloescht und tauchen deshalb
        // weder in der Liste noch in der Suche auf. Sie muessen aber
        // erreichbar bleiben, sonst liesse sich die Bulk-Aktion
        // "wiederherstellen" nicht mehr ausloesen — dafuer der Filter unten.
        if ($request->filter === 'locked') {
            $query->where('is_deleted', true);
        } else {
            $query->where('is_deleted', false);
        }

        if ($request->filled('q')) {
            $query->search($request->string('q')->toString(), true);
        }

        if ($request->filter === 'missing_tmdb') {
            $query->whereNull('tmdb_id');
        }

        if ($request->filter === 'missing_cover') {
            $query->withoutCover();
        }

        if ($request->filter === 'missing_trailer') {
            $query->withoutTrailer();
        }

        // Auswahl nur aus dem, was in dieser Liste (aktiv bzw. gesperrt) vorkommt
        $options = MovieFilter::options((clone $query));
        MovieFilter::apply($query, $request);

        // Fuer "alle Treffer markieren", auch ueber die Seite hinaus
        $allIds = $query->clone()->pluck('id');

        $perPage = \App\Models\Setting::get('items_per_page', 20);
        $movies = $query->tap(fn ($w) => MovieSort::apply($w, MovieSort::current()))->paginate($perPage);

        $movies->withQueryString();

        return view('admin.movies.index', compact('movies', 'allIds', 'options'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        // Filme werden ueber den TMDb-Import angelegt (kein manuelles Formular).
        return redirect()->route('admin.tmdb.index');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store()
    {
        // To be implemented
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Movie $movie)
    {
        return view('admin.movies.edit', compact('movie'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Movie $movie, TmdbService $tmdb)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'year' => 'required|integer',
            'collection_type' => 'required|string',
            'tag' => 'nullable|string|max:50',
            'genre' => 'nullable|string',
            'runtime' => 'nullable|integer',
            'rating' => 'nullable|numeric|min:0|max:100',
            'rating_age' => 'nullable|integer|min:0|max:21',
            'rating_label' => 'nullable|string|max:30',
            'rating_country' => 'nullable|in:'.implode(',', array_keys(\App\Support\AgeRating::COUNTRIES)),
            'created_at' => 'nullable|date',
            'trailer_url' => 'nullable|url',
            'overview' => 'nullable|string',
            'tmdb_id' => 'nullable|integer',
            'edition' => 'nullable|string|max:120',
            'region_code' => 'nullable|string|max:20',
            'disc_location' => 'nullable|string|max:120',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0|max:999999',
            'purchase_currency' => 'nullable|string|regex:/^[A-Z]{3}$/',
            'purchase_place' => 'nullable|string|max:120',
            'purchase_place_url' => ['nullable', 'string', 'max:255', 'regex:#^https?://\S+$#i'],
            'upc' => 'nullable|string|max:32',
            'case_type' => 'nullable|string|max:60',
            'srp' => 'nullable|numeric|min:0|max:999999',
            'srp_currency' => 'nullable|string|regex:/^[A-Z]{3}$/',
            'count_as' => 'nullable|integer|min:1|max:999',
            'received_as_gift' => 'nullable|boolean',
            'gift_from' => 'nullable|string|max:120',
            'media_company' => 'nullable|string|max:190',
            'original_title' => 'nullable|string|max:255',
            'sort_title' => 'nullable|string|max:255',
            'countries' => 'nullable|string|max:190',
            'release_date' => 'nullable|date',
            'notes' => 'nullable|string|max:10000',
            'studios' => 'nullable|string|max:2000',
            'condition' => 'nullable|in:new,like_new,good,acceptable,damaged',
            'cover_id' => 'nullable|string',
            'backdrop_id' => 'nullable|string',
            'cover_upload' => 'nullable|image|max:4096',
            'backdrop_upload' => 'nullable|image|max:10240',
            'actors' => 'nullable|array',
            'actors.*.id' => 'required|integer|exists:actors,id',
            'actors.*.role' => 'nullable|string|max:255',
            'actors.*.is_main_role' => 'nullable|boolean',
            'actors.*.sort_order' => 'required|integer',
        ]);

        $this->handleManualUploads($validated, $request);
        $this->handleImageDownloads($validated);

        // Sync Actors: Prefer manual list from request, fallback to TMDb sync if empty but ID present
        if ($request->has('actors')) {
            $actorSyncData = [];
            foreach ($request->actors as $actorData) {
                $actorSyncData[$actorData['id']] = [
                    'role' => $actorData['role'] ?? '',
                    'is_main_role' => isset($actorData['is_main_role']),
                    'sort_order' => $actorData['sort_order'] ?? 0,
                ];
            }
            $movie->actors()->sync($actorSyncData);
        } elseif (! empty($validated['tmdb_id'])) {
            $this->syncActors($movie, $validated, $tmdb);
        }

        // Das Land gehoert zur auslaendischen Freigabe
        if (array_key_exists('rating_label', $validated) && blank($validated['rating_label'])) {
            $validated['rating_country'] = null;
        }

        // Kein Geschenk mehr: auch den Namen nicht stehen lassen.
        if (array_key_exists('received_as_gift', $validated) && ! $validated['received_as_gift']) {
            $validated['gift_from'] = null;
        }
        // Studios kommen als kommagetrennter Text; nur synchronisieren, wenn
        // das Feld mitgeschickt wurde.
        if ($request->has('studios')) {
            Studio::syncFor($movie, explode(',', (string) ($validated['studios'] ?? '')));
        }
        unset($validated['studios']);

        $movie->update($validated);
        $this->logMovieActivity($movie, 'MOVIE_UPDATE');

        return redirect()->route('admin.movies.index')->with('success', 'Film "'.$movie->title.'" wurde erfolgreich aktualisiert.');
    }

    protected function handleImageDownloads(array &$validated)
    {
        if (! empty($validated['cover_id']) && str_starts_with($validated['cover_id'], '/')) {
            $filename = $this->downloadTmdbImage($validated['cover_id'], 'w500', 'covers');
            if ($filename) {
                $validated['cover_id'] = $filename;
            }
        }

        if (! empty($validated['backdrop_id']) && str_starts_with($validated['backdrop_id'], '/')) {
            $filename = $this->downloadTmdbImage($validated['backdrop_id'], 'w1280', 'backdrops');
            if ($filename) {
                $validated['backdrop_id'] = $filename;
            }
        }
    }

    protected function handleManualUploads(array &$validated, Request $request)
    {
        if ($request->hasFile('cover_upload')) {
            $file = $request->file('cover_upload');
            // Str::random statt time(): zwei Uploads in derselben Sekunde ueberschrieben
            // einander sonst, und der zweite Film zeigte das Cover des ersten.
            $filename = 'covers/custom_'.Str::random(20).'.'.$file->guessExtension();
            $file->storeAs('', $filename, 'public');
            $validated['cover_id'] = $filename;
        }

        if ($request->hasFile('backdrop_upload')) {
            $file = $request->file('backdrop_upload');
            $filename = 'backdrops/custom_'.Str::random(20).'.'.$file->guessExtension();
            $file->storeAs('', $filename, 'public');
            $validated['backdrop_id'] = $filename;
        }
    }

    protected function downloadTmdbImage(string $path, string $size, string $folder): ?string
    {
        try {
            $response = Http::get("https://image.tmdb.org/t/p/{$size}".$path);
            if ($response->successful()) {
                $prefix = $folder === 'backdrops' ? 'tmdb_backdrop_' : 'tmdb_';
                $filename = $prefix.ltrim($path, '/');
                Storage::disk('public')->put($folder.'/'.$filename, $response->body());

                return $folder.'/'.$filename;
            }
            Log::error("TMDb Image Download Failed ({$folder}): HTTP ".$response->status());
        } catch (\Exception $e) {
            Log::error("Failed to download TMDb image ({$folder}): ".$e->getMessage());
        }

        return null;
    }

    protected function syncActors(Movie $movie, array $validated, TmdbService $tmdb)
    {
        try {
            $type = $validated['collection_type'] === 'Serie' ? 'tv' : 'movie';
            $details = $type === 'tv' ? $tmdb->getTvDetails($validated['tmdb_id']) : $tmdb->getMovieDetails($validated['tmdb_id']);
            if (! isset($details['credits']['cast'])) {
                return;
            }

            $cast = array_slice($details['credits']['cast'], 0, 10);
            $actorSyncData = [];
            foreach ($cast as $person) {
                $actor = $this->findOrCreateActor($person);
                $this->downloadActorProfileIfMissing($actor, $person['profile_path'] ?? null);
                $actorSyncData[$actor->id] = [
                    'role' => $person['character'] ?? '',
                    'is_main_role' => ($person['order'] ?? 99) < 3,
                    'sort_order' => $person['order'] ?? 99,
                ];
            }

            $movie->actors()->sync($actorSyncData);
        } catch (\Exception $e) {
            Log::error('Failed to sync actors during update: '.$e->getMessage());
        }
    }

    protected function findOrCreateActor(array $person): Actor
    {
        $nameParts = explode(' ', $person['name'], 2);
        $firstName = $nameParts[0];
        $lastName = $nameParts[1] ?? '';

        $actor = Actor::where('tmdb_id', $person['id'])->first();

        if (! $actor) {
            $actor = Actor::where('first_name', $firstName)->where('last_name', $lastName)->first();
        }

        if ($actor) {
            if (! $actor->tmdb_id) {
                $actor->update(['tmdb_id' => $person['id']]);
            }

            return $actor;
        }

        return Actor::create([
            'tmdb_id' => $person['id'],
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
    }

    protected function downloadActorProfileIfMissing(Actor $actor, ?string $profilePath)
    {
        if (empty($profilePath) || ! empty($actor->profile_path)) {
            return;
        }

        try {
            $response = Http::get('https://image.tmdb.org/t/p/w185'.$profilePath);
            if ($response->successful()) {
                $filename = 'actors/tmdb_'.ltrim($profilePath, '/');
                Storage::disk('public')->put($filename, $response->body());
                $actor->update(['profile_path' => $filename]);
            }
        } catch (\Exception $e) {
            Log::error('Failed to download TMDb actor profile: '.$e->getMessage());
        }
    }

    protected function logMovieActivity(Movie $movie, string $action)
    {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'details' => json_encode([
                'movie_id' => $movie->id,
                'title' => $movie->title,
            ]),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Movie $movie)
    {
        // is_deleted-Flag statt Hard-Delete (wie Bulk-Aktion & API-Endpunkt) - sonst
        // verschwindet die Zeile spurlos aus der DB und Sync-Clients (Desktop-App)
        // erfahren nie von der Löschung, da der Delta-Export sie nicht mehr finden kann.
        $movie->update(['is_deleted' => true, 'deleted_at' => now()]);
        $this->logMovieActivity($movie, 'MOVIE_DELETE');

        return redirect()->route('admin.movies.index')->with('success', 'Film gelöscht.');
    }

    // ─── CSV Export ────────────────────────────────────────────────────────────

    public function export()
    {
        $movies = Movie::where('is_deleted', false)
            ->orderBy('title')
            ->get(['title', 'year', 'genre', 'collection_type', 'runtime', 'rating', 'director', 'overview', 'tmdb_id', 'trailer_url', 'created_at']);

        $filename = 'filmsammlung_' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($movies) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM for Excel
            fputcsv($handle, ['Titel', 'Jahr', 'Genre', 'Typ', 'Laufzeit (min)', 'Bewertung', 'Regisseur', 'Beschreibung', 'TMDb ID', 'Trailer URL', 'Hinzugefügt am'], ';');
            foreach ($movies as $movie) {
                fputcsv($handle, [
                    $movie->title,
                    $movie->year,
                    $movie->genre,
                    $movie->collection_type,
                    $movie->runtime,
                    $movie->rating,
                    $movie->director,
                    $movie->overview,
                    $movie->tmdb_id,
                    $movie->trailer_url,
                    $movie->created_at?->format('d.m.Y'),
                ], ';');
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ─── Duplicate Detection ───────────────────────────────────────────────────

    public function duplicates()
    {
        $duplicateGroups = Movie::where('is_deleted', false)
            ->selectRaw('title, year, COUNT(*) as count')
            ->groupBy('title', 'year')
            ->having('count', '>', 1)
            ->orderByDesc('count')
            ->get()
            ->map(function ($group) {
                $group->movies = Movie::where('title', $group->title)
                    ->where('year', $group->year)
                    ->where('is_deleted', false)
                    ->get();
                return $group;
            });

        return view('admin.movies.duplicates', compact('duplicateGroups'));
    }

    // ─── Batch Action ──────────────────────────────────────────────────────────

    public function batchAction(Request $request)
    {
        // Die Verwaltung schickt die IDs als eine Liste ("1,2,3"). Einzelne
        // Formularfelder wuerde PHP ab 1000 Stueck (max_input_vars) kappen.
        if (is_string($request->ids)) {
            $request->merge(['ids' => array_filter(explode(',', $request->ids), 'strlen')]);
        }

        $fields = \App\Support\BatchFields::all();
        $field = $fields[$request->input('field')] ?? null;

        $validated = $request->validate([
            'action' => 'required|in:delete,restore,set',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'field' => ['required_if:action,set', 'nullable', Rule::in(array_keys($fields))],
            'value' => [
                $field && ($field['required'] ?? false) ? 'required' : 'nullable',
                'string',
                'max:'.($field['max'] ?? 255),
                ...($field && isset($field['options']) ? [Rule::in(array_keys($field['options']))] : []),
            ],
        ], [], ['value' => $field['label'] ?? 'Wert', 'field' => 'Feld']);

        $changes = match ($validated['action']) {
            'delete' => ['is_deleted' => true, 'deleted_at' => now()],
            'restore' => ['is_deleted' => false, 'deleted_at' => null],
            'set' => [$validated['field'] => $validated['value'] ?? null],
        };

        // In Paketen: SQLite begrenzt, wie viel in eine Abfrage passt
        $count = DB::transaction(fn () => collect($validated['ids'])->map(fn ($id) => (int) $id)->unique()->chunk(500)
            ->sum(fn ($ids) => Movie::whereIntegerInRaw('id', $ids->values()->all())->update($changes)));

        // Der Typ eines Box-Sets gilt auch fuer seine Teile
        if (isset($changes['collection_type'])) {
            collect($validated['ids'])->map(fn ($id) => (int) $id)->chunk(500)
                ->each(fn ($ids) => Movie::whereIntegerInRaw('boxset_parent', $ids->values()->all())->update($changes));
        }

        return back()->with('success', match ($validated['action']) {
            'delete' => "{$count} Filme wurden deaktiviert.",
            'restore' => "{$count} Filme wurden wiederhergestellt.",
            'set' => ($value = $validated['value'] ?? null) === null
                ? "{$field['label']} bei {$count} Filmen geleert."
                : "{$field['label']} bei {$count} Filmen auf \"".($field['options'][$value] ?? $value)."\" gesetzt.",
        });
    }

    /**
     * Trigger the Smart Trailer Sync via Artisan command.
     */
    public function smartTrailerSync()
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('movies:smart-trailer');
            $output = \Illuminate\Support\Facades\Artisan::output();

            // Match "Fertig! X von Y Filmen wurden aktualisiert."
            if (preg_match('/Fertig! (\d+) von (\d+) Filmen wurden aktualisiert./', $output, $matches)) {
                $count = $matches[1];
                $message = $count > 0 
                    ? "Smart Trailer Sync beendet. {$count} neue Trailer wurden hinzugefügt."
                    : "Smart Trailer Sync beendet. Es wurden keine neuen Trailer gefunden.";
                
                return back()->with('success', $message);
            }

            return back()->with('success', 'Smart Trailer Sync beendet.');
        } catch (\Exception $e) {
            return back()->with('error', 'Fehler beim Trailer-Sync: ' . $e->getMessage());
        }
    }
}
