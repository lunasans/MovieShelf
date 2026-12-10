<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Actor;
use App\Models\ExternalMovie;
use App\Models\Movie;
use App\Models\MovieList;
use App\Models\Studio;
use App\Services\DvdProfiler\DetailsParser;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class XmlImportController extends Controller
{
    public function index()
    {
        $files = Storage::disk('local')->files('admin/xml');
        $xmlFiles = array_map(function ($file) {
            return [
                'name' => basename($file),
                'size' => Storage::disk('local')->size($file),
                'modified' => Storage::disk('local')->lastModified($file),
            ];
        }, array_filter($files, fn ($f) => Str::endsWith($f, '.xml')));

        usort($xmlFiles, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return view('admin.import.index', compact('xmlFiles'));
    }

    public function import(Request $request)
    {
        Log::info('XML Import gestartet');
        // Groessere Sammlungen exportieren DVD Profiler schnell ueber 8 MB.
        // Das Limit folgt daher den 64 MB aus php.ini/nginx.conf (in KB).
        $request->validate([
            'xml_file' => 'required|file|max:65536',
            'full_sync' => 'nullable|boolean',
        ]);

        $file = $request->file('xml_file');
        Log::info('Datei empfangen: '.$file->getClientOriginalName());

        $xmlContent = $this->getXmlContentFromRequest($file);

        if (empty($xmlContent)) {
            Log::warning('Import abgebrochen: Keine XML-Daten gefunden');

            return back()->with('error', 'Keine XML-Daten in der Datei gefunden.');
        }

        try {
            return $this->processXml($xmlContent, $request->boolean('full_sync'));
        } catch (Exception $e) {
            Log::error('Import Exception: '.$e->getMessage());

            return back()->with('error', 'Fehler beim XML-Parsing: '.$e->getMessage());
        }
    }

    private function getXmlContentFromRequest($file): string
    {
        $maxSize = 104857600; // 100 MB limit

        if ($file->getClientOriginalExtension() === 'zip') {
            return $this->extractXmlFromZip($file, $maxSize);
        }

        // Limit file_get_contents to prevent memory exhaustion
        $content = file_get_contents($file->getRealPath(), false, null, 0, $maxSize);

        return $content !== false ? $content : '';
    }

    private function extractXmlFromZip($file, int $maxSize): string
    {
        $zip = new ZipArchive;
        $xmlContent = '';

        if ($zip->open($file->getRealPath()) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);
                if (Str::endsWith(strtolower($entry), '.xml')) {
                    $stat = $zip->statIndex($i);
                    if ($stat['size'] > $maxSize) {
                        $zip->close();
                        throw new \LengthException('Die extrahierte XML-Datei ist zu gross (max. 100 MB).');
                    }
                    // Limit extraction to max size
                    $xmlContent = $zip->getFromName($entry, $maxSize);
                    break;
                }
            }
            $zip->close();
        }

        return $xmlContent;
    }

    protected function processXml(string $xmlContent, bool $fullSync = false)
    {
        $xml = $this->loadXml($xmlContent);
        if ($xml instanceof RedirectResponse) {
            return $xml;
        }

        $dvdElements = $this->extractDvdElements($xml);
        if (empty($dvdElements)) {
            Log::warning('Import abgebrochen: Keine DVD-Elemente gefunden.');

            return back()->with('error', 'Keine DVD-Elemente in der XML gefunden.');
        }

        // Save XML for history
        $path = 'admin/xml/import_'.date('Ymd_His').'.xml';
        Storage::disk('local')->put($path, $xmlContent);

        return $this->performImport($dvdElements, $fullSync);
    }

    private function loadXml(string $xmlContent)
    {
        libxml_use_internal_errors(true);
        if (function_exists('libxml_set_external_entity_loader')) {
            libxml_set_external_entity_loader(null);
        }

        $xml = simplexml_load_string($xmlContent, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        if ($xml === false) {
            $errors = libxml_get_errors();
            $msg = ! empty($errors) ? $errors[0]->message : 'Unbekannter Fehler';

            return back()->with('error', 'Ungültige XML-Struktur: '.$msg);
        }

        return $xml;
    }

    private function extractDvdElements($xml): array
    {
        $dvdElements = $xml->xpath('//DVD');

        return $dvdElements ?: (array) $xml->DVD;
    }

    private function performImport(array $dvdElements, bool $fullSync = false)
    {
        $stats = ['imported' => 0, 'updated' => 0, 'linked' => 0, 'wished' => 0, 'hidden' => 0];

        DB::beginTransaction();
        try {
            $relations = $this->buildBoxsetRelations($dvdElements);

            // DVD-Profiler-ID -> Film-ID der in dieser Datei gefundenen Titel.
            $idMapping = [];

            foreach ($dvdElements as $dvd) {
                [$result, $movieId] = $this->importMovie($dvd);
                $stats[$result] = ($stats[$result] ?? 0) + 1;
                if ($movieId !== null) {
                    $idMapping[trim((string) $dvd->ID)] = $movieId;
                }
            }

            $linkCount = $this->linkBoxsets($idMapping, $relations);

            // Vollabgleich: nur Filme aus einem frueheren DVD-Profiler-Import,
            // die nicht mehr in der Datei stehen. Was in MovieShelf selbst
            // angelegt wurde (TMDb, von Hand), hat keine DVD-Profiler-ID und
            // bleibt unberuehrt.
            if ($fullSync) {
                $stats['hidden'] = $this->hideMissing(array_keys($idMapping));
            }

            DB::commit();

            $message = "Import abgeschlossen: {$stats['imported']} neu, {$stats['updated']} aktualisiert";
            if ($stats['linked'] > 0) {
                $message .= ", {$stats['linked']} mit vorhandenen Filmen verknüpft";
            }
            $message .= ". $linkCount BoxSets verknüpft.";
            if ($stats['wished'] > 0) {
                $message .= " {$stats['wished']} Titel auf Wunschliste/Bestellt.";
            }
            if ($fullSync) {
                $message .= " Vollabgleich: {$stats['hidden']} nicht mehr enthaltene Filme gesperrt.";
            }
            Log::info($message);

            return back()->with('success', $message);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Import Loop Error: '.$e->getMessage());

            return back()->with('error', 'Import fehlgeschlagen: '.$e->getMessage());
        }
    }

    private function buildBoxsetRelations(array $dvdElements): array
    {
        $relations = [];

        foreach ($dvdElements as $dvd) {
            $origId = trim((string) $dvd->ID);

            if ($origId !== '' && isset($dvd->BoxSet->Contents->Content)) {
                $children = [];
                foreach ($dvd->BoxSet->Contents->Content as $content) {
                    $children[] = trim((string) $content);
                }
                if (! empty($children)) {
                    $relations[$origId] = $children;
                }
            }
        }

        return $relations;
    }

    /**
     * Sperrt Filme mit DVD-Profiler-ID, die nicht in der Datei stehen - wie das
     * manuelle Sperren mit deleted_at, damit Frist und Delta-Sync greifen.
     */
    private function hideMissing(array $profilerIdsInFile): int
    {
        $inFile = array_flip($profilerIdsInFile);

        $ids = Movie::whereNotNull('dvdprofiler_id')
            ->where('is_deleted', false)
            ->pluck('dvdprofiler_id', 'id')
            ->reject(fn ($profilerId) => isset($inFile[$profilerId]))
            ->keys();

        foreach ($ids->chunk(500) as $chunk) {
            Movie::whereIn('id', $chunk)->update(['is_deleted' => true, 'deleted_at' => now()]);
        }

        return $ids->count();
    }

    /**
     * @return array{0: string, 1: int|null} Ergebnis und Film-ID
     */
    private function importMovie($dvd): array
    {
        $collectionNo = (int) $dvd->CollectionNumber;
        if ($collectionNo <= 0 && ! $this->isOwned($dvd)) {
            // Weder Sammlungsnummer noch als Besitz markiert.
            return [$this->importWish($dvd), null];
        }

        $profilerId = trim((string) $dvd->ID);
        $title = trim((string) $dvd->Title);
        if ($profilerId === '' || $title === '') {
            return ['skipped', null];
        }
        $year = (int) $dvd->ProductionYear ?: null;

        // 1. Schon einmal importiert?  2. Gleicher Film aus TMDb/von Hand?
        $movie = Movie::where('dvdprofiler_id', $profilerId)->first();
        $result = 'updated';
        if (! $movie) {
            $movie = $this->findLinkCandidate($title, $year);
            $result = $movie ? 'linked' : 'imported';
        }

        $parser = new DetailsParser;
        $genres = $this->names($dvd->Genres->Genre ?? null);
        $released = $this->text($dvd->Released ?? null);

        $descriptive = [
            'title' => $title,
            'year' => $year,
            // Alle Genres, mit Komma getrennt - wie beim TMDb-Import
            'genre' => $genres ? Str::limit(implode(', ', $genres), 255, '') : '',
            'original_title' => ($ot = $this->text($dvd->OriginalTitle ?? null)) !== null && $ot !== $title ? Str::limit($ot, 255, '') : null,
            'sort_title' => ($st = $this->text($dvd->SortTitle ?? null)) !== null && $st !== $title ? Str::limit($st, 255, '') : null,
            'countries' => $parser->countries($dvd),
            'director' => $parser->director($dvd),
            'runtime' => (int) $dvd->RunningTime ?: null,
            // Alter, Bezeichnung und Land gehoeren zusammen, TMDb-Filme behalten ihre
            ...($movie?->tmdb_id && ($movie->rating_age !== null || filled($movie->rating_label)) ? [] : \App\Support\AgeRating::fromProfiler($dvd)),
            'overview' => trim((string) ($dvd->Overview ?? '')),
            'cover_id' => $profilerId,
        ];

        // Fehlen Original-/Sortiertitel, Laender oder Regie im Export, bleiben von Hand
        // gepflegte Werte stehen.
        foreach (['original_title', 'sort_title', 'countries', 'director'] as $key) {
            if ($descriptive[$key] === null) {
                unset($descriptive[$key]);
            }
        }

        // Filme mit TMDb-Anbindung haben dort meist bessere Beschreibung und
        // Cover. Bei ihnen fuellt der Import nur leere Felder.
        // Ein nur abgeleiteter Sortiertitel zaehlt dabei als leer.
        if ($movie && $movie->tmdb_id) {
            if ($movie->sort_title === \App\Support\SortTitle::derive($movie->title)) {
                $movie->sort_title = null;
            }
            $descriptive = array_filter(
                $descriptive,
                fn ($value, $key) => $value !== null && $value !== '' && blank($movie->{$key}),
                ARRAY_FILTER_USE_BOTH
            );
        }

        $data = $descriptive + [
            'dvdprofiler_id' => $profilerId,
            // DVD Profilers CollectionType (Owned/Ordered/Wish List) ist kein
            // collection_type im Sinne von MovieShelf (Film|Serie). Eine von
            // Hand gesetzte Serie bleibt beim erneuten Import erhalten.
            'collection_type' => $movie && $movie->collection_type === 'Serie' ? 'Serie' : 'Film',
            'in_collection' => true,
            'is_deleted' => false,
            'deleted_at' => null,
        ];

        // Die Sammlungsnummer ist eindeutig. Haelt sie schon ein anderer Film,
        // bleibt sie bei dem - der Import ueberschreibt nichts Fremdes.
        // Ohne Nummer im Export bleibt eine vorhandene stehen.
        if ($collectionNo > 0) {
            $holder = Movie::where('collection_no', $collectionNo)->value('id');
            if ($holder === null || ($movie && $holder === $movie->id)) {
                $data['collection_no'] = $collectionNo;
            }
        }

        // Physische Sammlungsdaten: nur uebernehmen, was im Export steht, damit
        // ein Re-Import keine in MovieShelf gepflegten Werte leert.
        [$price, $currency] = $this->money($dvd->PurchaseInfo->PurchasePrice ?? null);
        [$srp, $srpCurrency] = $this->money($dvd->SRP ?? null);
        $countAs = $this->text($dvd->CountAs ?? null);
        $physical = [
            'tag' => $this->mediaTag($dvd),
            // DVD Profiler nennt die Edition "DistTrait".
            'edition' => ($e = $this->text($dvd->DistTrait ?? null)) !== null ? Str::limit($e, 120, '') : null,
            'region_code' => $this->regions($dvd),
            'disc_location' => $this->discLocation($dvd),
            'purchase_date' => $this->purchaseDate($dvd),
            'purchase_price' => $price,
            'purchase_currency' => $currency,
            'purchase_place' => ($p = $this->text($dvd->PurchaseInfo->PurchasePlace ?? null)) !== null ? Str::limit($p, 120, '') : null,
            'purchase_place_url' => $this->url($dvd->PurchaseInfo->PurchasePlaceWebsite ?? null),
            'upc' => ($upc = $this->text($dvd->UPC ?? null)) !== null ? Str::limit($upc, 32, '') : null,
            // Huelle, z.B. "Steelbook", "Keep Case", "Digipak"
            'case_type' => ($c = $this->text($dvd->CaseType ?? null)) !== null ? Str::limit($c, 60, '') : null,
            'srp' => $srp,
            'srp_currency' => $srpCurrency,
            // "Zaehlt als": eine Box kann z.B. als 3 Titel zaehlen
            'count_as' => $countAs !== null && ctype_digit($countAs) && (int) $countAs >= 1 ? min((int) $countAs, 999) : null,
            // Label der Disc, z.B. "Paramount Home Entertainment"
            'media_company' => ($mc = $this->names($dvd->MediaCompanies->MediaCompany ?? null)) ? Str::limit(implode(', ', $mc), 190, '') : null,
            // Erscheinungsdatum dieser Ausgabe (nicht Kinostart)
            'release_date' => $released !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $released) ? substr($released, 0, 10) : null,
        ];
        $data += array_filter($physical, fn ($v) => $v !== null);
        $data += $this->gift($dvd);

        // Notizen: ein leerer <Notes/>-Block leert sie, ein fehlender laesst sie stehen.
        if (isset($dvd->Notes)) {
            $data['notes'] = $parser->notes($dvd);
        }

        // Bild/Ton, Extras, Discs, Crew, Bewertung, Tags, Ereignisse, Verleih,
        // Links: nur die Bloecke ersetzen, die im Export stehen.
        $details = $parser->parse($dvd);
        if ($details !== []) {
            $merged = array_merge($movie?->profiler_details ?? [], $details);
            $data['profiler_details'] = array_filter($merged, fn ($v) => $v !== null) ?: null;
        }

        if ($movie) {
            $movie->fill($data)->save();
        } else {
            $movie = new Movie($data + ['user_id' => auth()->id()]);
            // Wie bisher: ist die ID mit der Sammlungsnummer frei, bekommt der
            // Film sie - sonst die naechste freie.
            if ($collectionNo > 0 && ! Movie::whereKey($collectionNo)->exists()) {
                $movie->id = $collectionNo;
            }
            $movie->save();
        }

        // Darsteller aus DVD Profiler nur, wenn der Film noch keine hat oder
        // nicht aus TMDb stammt - TMDb-Besetzungen bleiben erhalten.
        if (! $movie->tmdb_id || ! $movie->actors()->exists()) {
            $this->syncActors($movie, $dvd);
        }

        // Studios nach derselben Regel: TMDb-Angaben bleiben, ein leerer
        // <Studios>-Block leert keine vorhandenen.
        $studios = $this->names($dvd->Studios->Studio ?? null);
        if ($studios && (! $movie->tmdb_id || ! $movie->studios()->exists())) {
            Studio::syncFor($movie, $studios);
        }

        // Stand der Titel frueher auf der Wunschliste und ist jetzt gekauft,
        // gehoert er nur noch in die Sammlung.
        $this->removeWish($profilerId);

        return [$result, $movie->id];
    }

    /**
     * Vorhandener Film ohne DVD-Profiler-ID mit gleichem Titel und Jahr.
     * Mehrdeutige Treffer werden nicht verknuepft - lieber ein Duplikat als
     * ein falsch zusammengelegter Film.
     */
    private function findLinkCandidate(string $title, ?int $year): ?Movie
    {
        if ($year === null) {
            return null;
        }

        // Titelvergleich in PHP: LOWER() kennt in SQLite nur ASCII ("Amélie").
        $needle = mb_strtolower(trim($title));
        $candidates = Movie::whereNull('dvdprofiler_id')
            ->where('year', $year)
            ->get(['id', 'title'])
            ->filter(fn ($m) => mb_strtolower(trim((string) $m->title)) === $needle);

        return $candidates->count() === 1 ? Movie::find($candidates->first()->id) : null;
    }

    /**
     * DVD Profilers CollectionType ohne eigene Sammlungsnummer -> Name der
     * MovieShelf-Liste, in der der Titel als externer Film landet.
     */
    private const WISH_LISTS = [
        'wish list' => 'Wunschliste',
        'ordered' => 'Bestellt',
    ];

    /**
     * Gehoert der Titel laut DVD Profiler zum Besitz? Teile einer Box haben dort
     * oft keine eigene Sammlungsnummer - die traegt nur die Box.
     */
    private function isOwned($dvd): bool
    {
        $type = strtolower(trim((string) ($dvd->CollectionType ?? '')));
        if (isset(self::WISH_LISTS[$type])) {
            return false;
        }

        return $type === 'owned'
            || strtolower(trim((string) ($dvd->CollectionType['IsPartOfOwnedCollection'] ?? ''))) === 'true';
    }

    /**
     * Nicht besessene Titel (Wunschliste/Bestellt) als externe Filme in die
     * gleichnamige Liste des importierenden Nutzers legen. Wiedererkannt
     * werden sie an der DVD-Profiler-ID, ein erneuter Import legt also keine
     * Duplikate an.
     */
    private function importWish($dvd): string
    {
        $type = strtolower(trim((string) ($dvd->CollectionType ?? '')));
        $listName = self::WISH_LISTS[$type] ?? null;
        $originalId = trim((string) $dvd->ID);
        $title = trim((string) $dvd->Title);

        if ($listName === null || $originalId === '' || $title === '' || ! auth()->check()) {
            return 'skipped';
        }

        $userId = auth()->id();

        $data = [
            'title' => $title,
            'year' => (int) $dvd->ProductionYear ?: null,
            'genre' => ($g = $this->names($dvd->Genres->Genre ?? null)) ? Str::limit(implode(', ', $g), 255, '') : null,
            'runtime' => (int) $dvd->RunningTime ?: null,
            'rating_age' => is_numeric((string) $dvd->RatingAge) ? (int) $dvd->RatingAge : null,
            'overview' => $this->text($dvd->Overview ?? null),
            'collection_type' => 'Film',
            // DVD Profiler: 1 (hoechste) bis 5; 0 oder leer = keine Prioritaet
            'wish_priority' => ($wp = $this->text($dvd->WishPriority ?? null)) !== null && ctype_digit($wp) && (int) $wp >= 1 && (int) $wp <= 5 ? (int) $wp : null,
        ];

        $external = ExternalMovie::firstOrNew(['user_id' => $userId, 'cover_id' => $originalId]);
        $external->fill($data)->save();

        $list = MovieList::firstOrCreate(['user_id' => $userId, 'name' => $listName]);
        $list->externalMovies()->syncWithoutDetaching([$external->id => ['added_at' => now()]]);

        return 'wished';
    }

    /** Externen Film zu einer DVD-Profiler-ID samt Listeneintraegen entfernen. */
    private function removeWish(string $originalId): void
    {
        if ($originalId === '' || ! auth()->check()) {
            return;
        }

        $ids = ExternalMovie::where('user_id', auth()->id())
            ->where('cover_id', $originalId)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('list_items')->where('item_type', 'external')->whereIn('item_id', $ids)->delete();
        ExternalMovie::whereIn('id', $ids)->delete();
    }

    /**
     * Texte wiederholter Elemente (z.B. <Studio>), leere entfernt.
     *
     * @return list<string>
     */
    private function names($nodes): array
    {
        if ($nodes === null) {
            return [];
        }

        $names = [];
        foreach ($nodes as $node) {
            if (($t = $this->text($node)) !== null) {
                $names[] = $t;
            }
        }

        return array_values(array_unique($names));
    }

    private function text($value): ?string
    {
        $s = trim((string) $value);

        return $s === '' ? null : $s;
    }

    private function mediaTag($dvd): ?string
    {
        if (! isset($dvd->MediaTypes)) {
            return null;
        }
        $m = $dvd->MediaTypes;

        return match (true) {
            (string) $m->UltraHD === 'true' => '4K',
            (string) $m->BluRay === 'true' => 'BluRay',
            (string) $m->HDDVD === 'true' => 'HD-DVD',
            (string) $m->DVD === 'true' => 'DVD',
            default => null,
        };
    }

    private function regions($dvd): ?string
    {
        if (! isset($dvd->Regions->Region)) {
            return null;
        }
        $regions = [];
        foreach ($dvd->Regions->Region as $region) {
            if (($r = $this->text($region)) !== null) {
                $regions[] = $r;
            }
        }

        return $regions ? Str::limit(implode(',', array_unique($regions)), 20, '') : null;
    }

    private function discLocation($dvd): ?string
    {
        if (! isset($dvd->Discs->Disc)) {
            return null;
        }
        foreach ($dvd->Discs->Disc as $disc) {
            if (($location = $this->text($disc->Location)) !== null) {
                $slot = $this->text($disc->Slot);

                return Str::limit($slot ? "$location / $slot" : $location, 120, '');
            }
        }

        return null;
    }

    /**
     * Geschenk-Angabe aus PurchaseInfo. Uebernommen wird nur der Name des
     * Schenkenden; E-Mail-Adresse und Telefonnummer bleiben bewusst aussen vor.
     * Fehlt ReceivedAsGift im Export, bleibt der gespeicherte Wert unberuehrt.
     *
     * @return array{received_as_gift?: bool, gift_from?: ?string}
     */
    private function gift($dvd): array
    {
        $flag = $this->text($dvd->PurchaseInfo->ReceivedAsGift ?? null);
        if ($flag === null) {
            return [];
        }

        if (strtolower($flag) !== 'true') {
            return ['received_as_gift' => false, 'gift_from' => null];
        }

        $from = $dvd->PurchaseInfo->GiftFrom ?? null;
        $name = $from !== null
            ? trim(trim((string) $from['FirstName']).' '.trim((string) $from['LastName']))
            : '';

        return ['received_as_gift' => true, 'gift_from' => $name !== '' ? Str::limit($name, 120, '') : null];
    }

    private function purchaseDate($dvd): ?string
    {
        $date = $this->text($dvd->PurchaseInfo->PurchaseDate ?? null);

        return $date && preg_match('/^\d{4}-\d{2}-\d{2}/', $date) ? substr($date, 0, 10) : null;
    }

    /** Website nur als http(s)-Adresse; alles andere (z.B. javascript:) wird verworfen. */
    private function url($node): ?string
    {
        $url = $this->text($node);

        return $url !== null && strlen($url) <= 255 && preg_match('#^https?://[^\s]+$#i', $url) ? $url : null;
    }

    /**
     * Betrag samt Waehrung aus einem Preis-Element (PurchaseInfo/PurchasePrice,
     * SRP). Die Waehrung steht im Attribut DenominationType (EUR, USD, ...);
     * fehlt sie, gilt Euro. Ohne verwertbaren Betrag (leer, 0) bleibt beides null.
     *
     * @return array{0: ?float, 1: ?string}
     */
    private function money($node): array
    {
        $price = $node !== null ? $this->text($node) : null;

        if ($price === null || ! is_numeric($price) || (float) $price <= 0) {
            return [null, null];
        }

        $currency = strtoupper(trim((string) $node['DenominationType']));
        // Fuer Bitcoin sind zwei Codes ueblich; gespeichert wird einer.
        if ($currency === 'XBT') {
            $currency = 'BTC';
        }
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            // Ohne Code hilft die Beschreibung, z.B. "Europe (Euro)".
            $currency = self::PROFILER_CURRENCIES[strtolower(trim((string) $node['DenominationDesc']))] ?? 'EUR';
        }

        // Gespeichert werden zwei Nachkommastellen. Was dabei auf 0 faellt
        // (z.B. 0,0004 BTC), wird nicht als "0,00" uebernommen.
        $amount = round((float) $price, 2);

        return $amount > 0 ? [$amount, $currency] : [null, null];
    }

    /** DenominationDesc der Standardwaehrungen von DVD Profiler => ISO-Code */
    private const PROFILER_CURRENCIES = [
        'argentina (peso)' => 'ARS', 'australia (dollar)' => 'AUD', 'bitcoin' => 'BTC', 'brazil (real)' => 'BRL',
        'canada (dollar)' => 'CAD', 'chile (peso)' => 'CLP', 'china (renminbi)' => 'CNY',
        'czech republic (koruna)' => 'CZK', 'denmark (krone)' => 'DKK', 'estonia (kroon)' => 'EEK',
        'europe (euro)' => 'EUR', 'great britain (pound)' => 'GBP', 'hong kong (dollar)' => 'HKD',
        'hungary (forint)' => 'HUF', 'iceland (krona)' => 'ISK', 'india (rupee)' => 'INR',
        'indonesia (rupiah)' => 'IDR', 'israel (shekel)' => 'ILS', 'japan (yen)' => 'JPY',
        'malaysia (ringgit)' => 'MYR', 'mexico (new peso)' => 'MXN', 'new zealand (dollar)' => 'NZD',
        'norway (krone)' => 'NOK', 'philippines (peso)' => 'PHP', 'poland (zloty)' => 'PLN',
        'romania (new leu)' => 'RON', 'russia (rouble)' => 'RUB', 'singapore (dollar)' => 'SGD',
        'slovakia (koruna)' => 'SKK', 'south africa (rand)' => 'ZAR', 'south korea (won)' => 'KRW',
        'sweden (krona)' => 'SEK', 'switzerland (franc)' => 'CHF', 'taiwan (dollar)' => 'TWD',
        'thailand (baht)' => 'THB', 'turkey (1 million lira)' => 'TRL', 'united states (dollar)' => 'USD',
        'vietnam (dong)' => 'VND',
    ];

    private function syncActors(Movie $movie, $dvd)
    {
        if (! isset($dvd->Actors->Actor)) {
            return;
        }

        // DVD Profiler exportiert Darsteller als Attribute
        // (<Actor FirstName="…" LastName="…" Role="…"/>); Kind-Elemente werden
        // als Rueckfall weiter gelesen.
        $field = fn ($xml, string $name) => trim((string) ($xml[$name] ?? $xml->{$name} ?? ''));

        $cast = [];
        foreach ($dvd->Actors->Actor as $actorXml) {
            $firstName = $field($actorXml, 'FirstName');
            $lastName = $field($actorXml, 'LastName');
            if ($firstName !== '' || $lastName !== '') {
                $cast[] = [$firstName, $lastName, $field($actorXml, 'Role')];
            }
        }

        // Ohne verwertbare Darsteller bleibt die bisherige Besetzung stehen.
        if ($cast === []) {
            return;
        }

        $movie->actors()->detach();
        foreach ($cast as $i => [$firstName, $lastName, $role]) {
            $actor = Actor::firstOrCreate(
                ['first_name' => $firstName, 'last_name' => $lastName],
                ['tmdb_id' => null]
            );
            // Ein Darsteller kann mehrere Rollen haben; der Pivot kennt nur eine.
            if ($movie->actors()->whereKey($actor->id)->exists()) {
                continue;
            }
            $movie->actors()->attach($actor->id, [
                'role' => $role,
                'is_main_role' => false,
                'sort_order' => $i,
            ]);
        }
    }

    private function linkBoxsets(array $idMapping, array $relations): int
    {
        $count = 0;
        foreach ($relations as $pOrigId => $children) {
            $parentId = $idMapping[$pOrigId] ?? null;
            if (! $parentId) {
                continue;
            }

            // Teile einer Serien-Box sind ebenfalls Serie
            $isSeries = Movie::whereKey($parentId)->seriesOnly()->exists();

            foreach ($children as $cOrigId) {
                $childId = $idMapping[$cOrigId] ?? null;
                if ($childId) {
                    Movie::where('id', $childId)->update(['boxset_parent' => $parentId]
                        + ($isSeries ? ['collection_type' => 'Serie'] : []));
                    $count++;
                }
            }
        }

        return $count;
    }

    public function destroy($filename)
    {
        $path = 'admin/xml/'.basename($filename);
        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);

            return back()->with('success', 'Datei gelöscht.');
        }

        return back()->with('error', 'Datei nicht gefunden.');
    }
}
