<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BackupController extends Controller
{
    protected $disk = BackupService::DISK;
    protected $backupPath = BackupService::PATH;

    public function __construct(private readonly BackupService $backups) {}

    public function index()
    {
        $this->authorizeAdmin();

        if (!Storage::disk($this->disk)->exists($this->backupPath)) {
            Storage::disk($this->disk)->makeDirectory($this->backupPath);
        }

        $files = Storage::disk($this->disk)->files($this->backupPath);
        $msFiles = array_values(array_map(function ($file) {
            return [
                'name' => basename($file),
                'size' => Storage::disk($this->disk)->size($file),
                'modified' => Storage::disk($this->disk)->lastModified($file),
            ];
        }, array_filter($files, fn ($f) => str_ends_with(strtolower($f), '.ms'))));

        usort($msFiles, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return view('admin.backup.index', compact('msFiles'));
    }

    public function create()
    {
        $this->authorizeAdmin();

        try {
            $result = $this->backups->create();
            Log::info('MovieShelf Backup erstellt: '.$result['filename'].' ('.$result['movies'].' Filme)');

            return back()->with('success', 'Backup erstellt: '.$result['filename'].'. Du kannst es unten herunterladen.');
        } catch (\Throwable $e) {
            Log::error('Backup Erstellung fehlgeschlagen: ' . $e->getMessage());
            return back()->with('error', 'Backup fehlgeschlagen: ' . $e->getMessage());
        }
    }

    public function restore(Request $request)
    {
        $this->authorizeAdmin();

        $request->validate(['backup_file' => 'required|file|max:512000']);

        $file = $request->file('backup_file');
        if (!str_ends_with(strtolower($file->getClientOriginalName()), '.ms')) {
            return back()->with('error', 'Ungültiges Dateiformat. Nur .ms-Dateien werden unterstützt.');
        }

        return $this->processMs($file->getRealPath());
    }

    public function restoreLocal(Request $request)
    {
        $this->authorizeAdmin();
        $request->validate(['filename' => 'required|string']);

        $safeFilename = $this->sanitizeFilename($request->filename);
        $filePath = Storage::disk($this->disk)->path($this->backupPath . '/' . $safeFilename);

        if (!file_exists($filePath)) {
            return back()->with('error', 'Datei nicht auf dem Server gefunden.');
        }

        return $this->processMs($filePath);
    }

    public function download(string $filename)
    {
        $this->authorizeAdmin();

        $path = $this->backupPath.'/'.$this->sanitizeFilename($filename);
        abort_unless(str_ends_with($path, '.ms') && Storage::disk($this->disk)->exists($path), 404);

        return Storage::disk($this->disk)->download($path);
    }

    public function destroy($filename)
    {
        $this->authorizeAdmin();

        $safeFilename = $this->sanitizeFilename($filename);
        $path = $this->backupPath . '/' . $safeFilename;

        if (Storage::disk($this->disk)->exists($path)) {
            Storage::disk($this->disk)->delete($path);
            return back()->with('success', 'Backup gelöscht.');
        }

        return back()->with('error', 'Datei nicht gefunden.');
    }

    protected function processMs(string $msPath): mixed
    {
        Log::info('MS Backup Restore gestartet: '.$msPath);

        try {
            $result = $this->backups->restore($msPath, (int) auth()->id());
        } catch (\Throwable $e) {
            Log::error('MS Restore Fehler: '.$e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'Fehler beim Wiederherstellen: '.$e->getMessage());
        }

        return back()->with('success', "Backup erfolgreich wiederhergestellt! ({$result['movies']} Filme, {$result['actors']} Schauspieler)");
    }

    protected function authorizeAdmin(): void
    {
        if (auth()->id() !== 1) {
            abort(403, 'Nur der Hauptadministrator darf Backups verwalten.');
        }
    }

    protected function sanitizeFilename(string $filename): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '', basename($filename));
    }
}
