<?php

namespace Tests\Feature;

use App\Models\Actor;
use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->admin = User::factory()->create(['id' => 1, 'is_admin' => true]);
    }

    private function createBackup(): string
    {
        $this->actingAs($this->admin)->post(route('admin.backup.create'))
            ->assertSessionHas('success')->assertSessionMissing('error');

        $files = Storage::disk('local')->files('backups/ms');
        $this->assertCount(1, $files);

        return basename($files[0]);
    }

    private function restore(string $filename)
    {
        return $this->actingAs($this->admin)->post(route('admin.backup.restore-local'), ['filename' => $filename]);
    }

    public function test_backup_brings_back_the_collection()
    {
        $movie = Movie::factory()->create(['title' => 'Der Pate', 'notes' => 'Geheim "Ä"']);
        $actor = Actor::factory()->create();
        $movie->actors()->attach($actor->id, ['role' => 'Don']);
        $studio = DB::table('studios')->insertGetId(['name' => 'Paramount']);
        DB::table('movie_studio')->insert(['movie_id' => $movie->id, 'studio_id' => $studio]);
        $list = DB::table('lists')->insertGetId(['user_id' => 1, 'name' => 'Favoriten']);
        DB::table('user_ratings')->insert(['user_id' => 1, 'movie_id' => $movie->id, 'rating' => 5]);
        Setting::set('site_title', 'Mein Regal');
        Storage::disk('public')->put('covers/pate.jpg', 'bild');

        $file = $this->createBackup();

        DB::table('movies')->delete();
        DB::table('lists')->delete();
        DB::table('user_ratings')->delete();
        DB::table('studios')->delete();
        Movie::factory()->create(['title' => 'Nach dem Backup']);
        Setting::set('site_title', 'Anders');
        Storage::disk('public')->delete('covers/pate.jpg');

        $this->restore($file)->assertSessionHas('success');

        $this->assertSame(['Der Pate'], Movie::pluck('title')->all());
        $this->assertSame('Geheim "Ä"', Movie::first()->notes);
        $this->assertSame('Don', Movie::first()->actors->first()->pivot->role);
        $this->assertDatabaseHas('studios', ['name' => 'Paramount']);
        $this->assertDatabaseHas('movie_studio', ['movie_id' => $movie->id, 'studio_id' => $studio]);
        $this->assertDatabaseHas('lists', ['id' => $list, 'user_id' => 1]);
        $this->assertDatabaseHas('user_ratings', ['user_id' => 1, 'movie_id' => $movie->id]);
        $this->assertSame('Mein Regal', Setting::get('site_title'));
        Storage::disk('public')->assertExists('covers/pate.jpg');
    }

    public function test_personal_data_follows_the_account_not_the_id()
    {
        $movie = Movie::factory()->create();
        $anna = User::factory()->create();
        $gone = User::factory()->create();
        foreach ([$anna, $gone] as $user) {
            DB::table('user_ratings')->insert(['user_id' => $user->id, 'movie_id' => $movie->id, 'rating' => 4]);
        }
        $file = $this->createBackup();

        // Auf der neuen Installation hat jemand anderes die alte ID
        $email = $anna->email;
        $oldId = $anna->id;
        DB::table('user_ratings')->delete();
        $gone->delete();
        $anna->delete();
        User::factory()->create(['id' => $oldId]);
        $again = User::factory()->create(['id' => 99, 'email' => $email]);

        $this->restore($file)->assertSessionHas('success');

        $this->assertSame([$again->id], DB::table('user_ratings')->pluck('user_id')->all());
    }

    public function test_backup_contains_no_accounts()
    {
        $file = $this->createBackup();

        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path('backups/ms/'.$file));
        $content = $zip->getFromName('manifest.json').$zip->getFromName('database.json');
        $zip->close();

        $this->assertStringNotContainsString($this->admin->email, $content);
        $this->assertStringNotContainsString($this->admin->password, $content);
    }

    public function test_stored_backup_can_be_downloaded()
    {
        $file = $this->createBackup();

        $this->get(route('admin.backup.index'))->assertSee(route('admin.backup.download', $file), false);
        $this->get(route('admin.backup.download', $file))->assertOk()->assertDownload($file);
        $this->get(route('admin.backup.download', 'fehlt.ms'))->assertNotFound();
    }

    public function test_only_the_main_admin_gets_to_the_backups()
    {
        $file = $this->createBackup();
        $other = User::factory()->create(['is_admin' => true]);

        $this->actingAs($other)->get(route('admin.backup.download', $file))->assertForbidden();
        $this->actingAs($other)->post(route('admin.backup.create'))->assertForbidden();
    }

    public function test_broken_backup_leaves_the_collection_alone()
    {
        Movie::factory()->create(['title' => 'Bleibt']);

        foreach (['{"movies":[{"id":7,"title":"A"},{"id":7,"title":"B"}]}', '{"actors":[]}', 'kaputt'] as $database) {
            $path = Storage::disk('local')->path('test.ms');
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('manifest.json', '{"version":"1.0","app":"MovieShelf SaaS"}');
            $zip->addFromString('database.json', $database);
            $zip->close();

            $this->actingAs($this->admin)->post(route('admin.backup.restore'), [
                'backup_file' => new UploadedFile($path, 'test.ms', null, null, true),
            ])->assertSessionHas('error');

            $this->assertSame(['Bleibt'], Movie::pluck('title')->all());
        }
    }

    public function test_archive_must_not_write_outside_its_folder()
    {
        $path = Storage::disk('local')->path('boese.ms');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('../../boese.php', 'x');
        $zip->close();

        $this->expectExceptionMessage('Sicherheitsrisiko');
        app(BackupService::class)->restore($path, 1);
    }

    public function test_older_backup_keeps_what_it_does_not_know()
    {
        DB::table('lists')->insert(['user_id' => 1, 'name' => 'Bleibt']);
        $path = Storage::disk('local')->path('alt.ms');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', '{"version":"1.0","app":"MovieShelf SaaS"}');
        $zip->addFromString('database.json', json_encode(['movies' => [['id' => 5, 'title' => 'Der Alte', 'year' => 1999, 'unbekannt' => 1]], 'actors' => [], 'film_actor' => []]));
        $zip->close();

        app(BackupService::class)->restore($path, 1);

        $this->assertDatabaseHas('movies', ['id' => 5, 'user_id' => 1]);
        $this->assertNotNull(DB::table('movies')->value('sort_title'));
        $this->assertDatabaseHas('lists', ['name' => 'Bleibt']);
    }
}
