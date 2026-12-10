<?php

namespace App\Services;

use App\Support\SortTitle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * .ms-Backups: ein ZIP aus manifest.json, database.json und den Bildern.
 *
 * Benutzerkonten sind bewusst nicht enthalten. Damit Bewertungen, Listen und
 * "Gesehen" beim Wiederherstellen trotzdem beim richtigen Konto landen, steht
 * im Manifest zu jeder Nutzer-ID der Hash der Mailadresse.
 */
class BackupService
{
    public const DISK = 'local';

    public const PATH = 'backups/ms';

    /** Bleibt so, damit Backups aelterer Versionen lesbar sind. */
    private const APP = 'MovieShelf SaaS';

    private const MEDIA = ['covers', 'backdrops', 'actors'];

    /** Werden beim Wiederherstellen geleert und neu befuellt. */
    private const TABLES = [
        'movies', 'actors', 'film_actor', 'studios', 'movie_studio', 'seasons', 'episodes',
        'external_movies', 'lists', 'list_items', 'user_ratings', 'user_watched', 'user_wishlist',
        'movie_user_watched', 'episode_user_watched', 'content_translations',
    ];

    /** @return array{filename: string, path: string, movies: int} */
    public function create(): array
    {
        set_time_limit(300);

        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory(self::PATH);

        $filename = 'backup_'.now()->format('Y-m-d_H-i-s').'.ms';
        $path = $disk->path(self::PATH.'/'.$filename);
        // Erst unter anderem Namen, damit ein Abbruch kein halbes Backup hinterlaesst
        $partial = $path.'.part';
        $json = $path.'.json';

        try {
            $this->writeDatabase($json);

            $zip = new ZipArchive;
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Konnte das Archiv nicht anlegen.');
            }

            $movies = DB::table('movies')->count();
            $zip->addFromString('manifest.json', json_encode([
                'version' => '2.0',
                'app' => self::APP,
                'shelf_version' => config('app.shelf_version'),
                'created_at' => now()->toIso8601String(),
                'accounts' => $this->accounts(),
                'counts' => ['movies' => $movies, 'actors' => DB::table('actors')->count()],
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            $zip->addFile($json, 'database.json');

            foreach (self::MEDIA as $folder) {
                $source = Storage::disk('public')->path($folder);
                if (! File::isDirectory($source)) {
                    continue;
                }

                foreach (File::allFiles($source) as $file) {
                    $name = 'media/'.$folder.'/'.str_replace('\\', '/', $file->getRelativePathname());
                    $zip->addFile($file->getRealPath(), $name);
                    // Bilder sind schon komprimiert
                    $zip->setCompressionName($name, ZipArchive::CM_STORE);
                }
            }

            if (! $zip->close()) {
                throw new RuntimeException('Das Archiv konnte nicht geschrieben werden. Ist genug Speicherplatz frei?');
            }

            File::move($partial, $path);

            return ['filename' => $filename, 'path' => $path, 'movies' => $movies];
        } finally {
            File::delete([$json, $partial]);
        }
    }

    /**
     * Ersetzt die aktuelle Sammlung durch die des Backups. $userId bekommt die
     * Filme zugeordnet.
     *
     * @return array{movies: int, actors: int}
     */
    public function restore(string $path, int $userId): array
    {
        set_time_limit(300);

        $tempDir = storage_path('app/temp_restore_'.uniqid());

        try {
            $this->extract($path, $tempDir);
            [$manifest, $database] = $this->read($tempDir);

            Schema::disableForeignKeyConstraints();

            try {
                DB::transaction(fn () => $this->import($database, $manifest['accounts'] ?? null, $userId));
            } finally {
                Schema::enableForeignKeyConstraints();
            }

            foreach (self::MEDIA as $folder) {
                if (File::isDirectory($tempDir.'/media/'.$folder)) {
                    $target = Storage::disk('public')->path($folder);
                    File::ensureDirectoryExists($target);
                    File::copyDirectory($tempDir.'/media/'.$folder, $target);
                }
            }

            return ['movies' => count($database['movies']), 'actors' => count($database['actors'] ?? [])];
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    /** Zeile fuer Zeile, damit auch grosse Sammlungen nicht am Speicher scheitern. */
    private function writeDatabase(string $path): void
    {
        $file = fopen($path, 'wb');
        if ($file === false) {
            throw new RuntimeException('Die Datenbank konnte nicht zwischengespeichert werden.');
        }

        try {
            fwrite($file, '{');
            foreach ([...self::TABLES, 'settings'] as $index => $table) {
                fwrite($file, ($index ? ',' : '').json_encode($table).':[');

                $first = true;
                foreach (DB::table($table)->cursor() as $row) {
                    fwrite($file, ($first ? '' : ',').json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
                    $first = false;
                }

                fwrite($file, ']');
            }
            fwrite($file, '}');
        } finally {
            fclose($file);
        }
    }

    private function extract(string $path, string $tempDir): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Ungültige .ms-Datei: kein gültiges Archiv.');
        }

        try {
            // Zip-Slip: nichts darf aus dem Zielordner herausfuehren
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)|^[/\\\\]|^[a-z]:#i', $name)) {
                    throw new RuntimeException('Sicherheitsrisiko: Ungültige Pfade im Archiv entdeckt.');
                }
            }

            File::ensureDirectoryExists($tempDir);
            if (! $zip->extractTo($tempDir)) {
                throw new RuntimeException('Das Archiv konnte nicht entpackt werden. Ist genug Speicherplatz frei?');
            }
        } finally {
            $zip->close();
        }
    }

    /** @return array{0: array<string, mixed>, 1: array<string, list<array<string, mixed>>>} */
    private function read(string $tempDir): array
    {
        $json = fn (string $file) => File::exists($tempDir.'/'.$file)
            ? json_decode(File::get($tempDir.'/'.$file), true)
            : null;

        $manifest = $json('manifest.json');
        if (! is_array($manifest) || ! isset($manifest['version']) || ($manifest['app'] ?? '') !== self::APP) {
            throw new RuntimeException('Das ist kein MovieShelf-Backup.');
        }

        $database = $json('database.json');
        // Ohne Filmtabelle nicht weitermachen, sonst waere die Sammlung danach leer
        if (! is_array($database) || ! isset($database['movies']) || ! is_array($database['movies'])) {
            throw new RuntimeException('Ungültiges Backup: Die Datenbank fehlt oder ist beschädigt.');
        }

        return [$manifest, $database];
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $database
     * @param  array<int|string, string>|null  $accounts
     */
    private function import(array $database, ?array $accounts, int $userId): void
    {
        $users = $this->userMap($accounts);

        // Tabellen, die ein aelteres Backup nicht kennt, bleiben unberuehrt
        foreach (self::TABLES as $table) {
            if (! isset($database[$table])) {
                continue;
            }

            DB::table($table)->delete();
            $columns = array_flip(Schema::getColumnListing($table));
            $rows = [];

            foreach ($database[$table] as $row) {
                $row = array_intersect_key($row, $columns);

                if ($table === 'movies') {
                    $row['user_id'] = $userId;
                } elseif (isset($row['user_id'])) {
                    // Das Konto gibt es hier nicht, die Daten gehoeren niemandem
                    if (! isset($users[$row['user_id']])) {
                        continue;
                    }
                    $row['user_id'] = $users[$row['user_id']];
                }

                $rows[] = $row;
            }

            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        DB::table('list_items')->whereNotIn('list_id', DB::table('lists')->select('id'))->delete();

        // Einstellungen ergaenzen statt ersetzen
        foreach ($database['settings'] ?? [] as $row) {
            DB::table('settings')->updateOrInsert(
                ['key' => $row['key']],
                array_intersect_key($row, array_flip(Schema::getColumnListing('settings')))
            );
        }

        // Aeltere Backups kennen noch keinen Sortiertitel
        SortTitle::backfill();
    }

    /** @return array<int, string> Nutzer-ID => Hash der Mailadresse */
    private function accounts(): array
    {
        return DB::table('users')->pluck('email', 'id')
            ->map(fn ($email) => hash('sha256', mb_strtolower((string) $email)))
            ->all();
    }

    /**
     * Nutzer-IDs im Backup => Nutzer-IDs hier. Aeltere Backups nennen keine
     * Konten, dort gelten die IDs unveraendert.
     *
     * @param  array<int|string, string>|null  $accounts
     * @return array<int, int>
     */
    private function userMap(?array $accounts): array
    {
        $here = $this->accounts();

        if ($accounts === null) {
            return array_combine(array_keys($here), array_keys($here));
        }

        $ids = array_flip($here);

        return array_map(fn ($hash) => $ids[$hash], array_filter($accounts, fn ($hash) => isset($ids[$hash])));
    }
}
