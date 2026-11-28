<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Actor;
use App\Models\Movie;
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
        $stats = ['imported' => 0, 'updated' => 0];

        DB::beginTransaction();
        try {
            // Nur beim Vollabgleich alles ausblenden, was nicht in der Datei
            // steht. Standardmaessig wird nur hinzugefuegt/aktualisiert - sonst
            // blendet jeder Teil-Import den restlichen Bestand aus.
            if ($fullSync) {
                Movie::where('is_deleted', false)->update(['is_deleted' => true]);
            }

            // Phase 1: Mapping
            [$idMapping, $parentChildRelations] = $this->buildMappings($dvdElements);

            // Phase 2: Import Movies
            foreach ($dvdElements as $dvd) {
                $result = $this->importMovie($dvd);
                if ($result === 'imported') {
                    $stats['imported']++;
                } elseif ($result === 'updated') {
                    $stats['updated']++;
                }
            }

            // Phase 3: Relations
            $linkCount = $this->linkBoxsets($idMapping, $parentChildRelations);

            DB::commit();
            Log::info("Import fertig: {$stats['imported']} neu, {$stats['updated']} aktualisiert.");

            return back()->with('success', "Import abgeschlossen: {$stats['imported']} neu, {$stats['updated']} aktualisiert. $linkCount BoxSets verknüpft.");
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Import Loop Error: '.$e->getMessage());

            return back()->with('error', 'Import fehlgeschlagen: '.$e->getMessage());
        }
    }

    private function buildMappings(array $dvdElements): array
    {
        $idMapping = [];
        $relations = [];

        foreach ($dvdElements as $dvd) {
            $collNum = (int) $dvd->CollectionNumber;
            $origId = trim((string) $dvd->ID);

            if ($collNum > 0 && ! empty($origId)) {
                $idMapping[$origId] = $collNum;
            }

            if (isset($dvd->BoxSet->Contents->Content)) {
                $children = [];
                foreach ($dvd->BoxSet->Contents->Content as $content) {
                    $children[] = trim((string) $content);
                }
                if (! empty($children)) {
                    $relations[$origId] = $children;
                }
            }
        }

        return [$idMapping, $relations];
    }

    private function importMovie($dvd): string
    {
        $id = (int) $dvd->CollectionNumber;
        if ($id <= 0) {
            return 'skipped';
        }

        $originalId = trim((string) $dvd->ID);
        $existing = Movie::find($id);

        $data = [
            'collection_no' => $id,
            'title' => trim((string) $dvd->Title),
            'year' => (int) $dvd->ProductionYear ?: null,
            'genre' => trim((string) ($dvd->Genres->Genre[0] ?? '')),
            'runtime' => (int) $dvd->RunningTime ?: null,
            'rating_age' => is_numeric((string) $dvd->RatingAge) ? (int) $dvd->RatingAge : null,
            'overview' => trim((string) ($dvd->Overview ?? '')),
            'cover_id' => $originalId,
            // DVD Profilers CollectionType (Owned/Ordered/Wish List) ist kein
            // collection_type im Sinne von MovieShelf (Film|Serie). Eine von
            // Hand gesetzte Serie bleibt beim erneuten Import erhalten.
            'collection_type' => $existing && $existing->collection_type === 'Serie' ? 'Serie' : 'Film',
            'in_collection' => true,
            'user_id' => auth()->id(),
            'is_deleted' => false,
        ];

        // Physische Sammlungsdaten: nur uebernehmen, was im Export steht, damit
        // ein Re-Import keine in MovieShelf gepflegten Werte leert.
        $physical = [
            'tag' => $this->mediaTag($dvd),
            'edition' => ($e = $this->text($dvd->Edition)) !== null ? Str::limit($e, 120, '') : null,
            'region_code' => $this->regions($dvd),
            'disc_location' => $this->discLocation($dvd),
            'purchase_date' => $this->purchaseDate($dvd),
            'purchase_price' => $this->purchasePrice($dvd),
        ];
        $data += array_filter($physical, fn ($v) => $v !== null);

        $movie = Movie::updateOrCreate(['id' => $id], $data);
        $this->syncActors($movie, $dvd);

        return $existing ? 'updated' : 'imported';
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

    private function purchaseDate($dvd): ?string
    {
        $date = $this->text($dvd->PurchaseInfo->Date ?? null);

        return $date && preg_match('/^\d{4}-\d{2}-\d{2}/', $date) ? substr($date, 0, 10) : null;
    }

    private function purchasePrice($dvd): ?float
    {
        $price = $this->text($dvd->PurchaseInfo->Price ?? null);

        return $price !== null && is_numeric($price) && (float) $price > 0 ? round((float) $price, 2) : null;
    }

    private function syncActors(Movie $movie, $dvd)
    {
        if (! isset($dvd->Actors->Actor)) {
            return;
        }

        $movie->actors()->detach();
        foreach ($dvd->Actors->Actor as $actorXml) {
            $firstName = trim((string) ($actorXml->FirstName ?? ''));
            $lastName = trim((string) ($actorXml->LastName ?? ''));

            if ($firstName || $lastName) {
                $actor = Actor::firstOrCreate(
                    ['first_name' => $firstName, 'last_name' => $lastName],
                    ['tmdb_id' => null]
                );
                $movie->actors()->attach($actor->id, [
                    'role' => trim((string) ($actorXml->Role ?? '')),
                    'is_main_role' => false,
                    'sort_order' => 0,
                ]);
            }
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

            foreach ($children as $cOrigId) {
                $childId = $idMapping[$cOrigId] ?? null;
                if ($childId) {
                    Movie::where('id', $childId)->update(['boxset_parent' => $parentId]);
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
