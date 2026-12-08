<?php

namespace Tests\Feature;

use App\Models\ExternalMovie;
use App\Models\Movie;
use App\Models\MovieList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class XmlImportControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Assuming your setup uses Spatie Permissions or a simple admin boolean.
        // We will just act as standard user if auth is enough, or setup admin.
        $this->admin = User::factory()->admin()->create();
    }

    public function test_index_shows_xml_files()
    {
        Storage::fake('local');
        Storage::disk('local')->put('admin/xml/test.xml', '<DVD></DVD>');

        $response = $this->actingAs($this->admin)->get('/admin/import');

        $response->assertStatus(200);
        $response->assertViewHas('xmlFiles');
    }

    public function test_import_fails_on_empty_xml()
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('empty.xml', '');

        $response = $this->actingAs($this->admin)->post('/admin/import', [
            'xml_file' => $file,
        ]);

        $response->assertSessionHas('error');
    }

    public function test_import_processes_valid_xml()
    {
        Storage::fake('local');

        $xmlContent = '<?xml version="1.0" encoding="UTF-8"?>
            <Collection>
                <DVD>
                    <ID>000000001</ID>
                    <CollectionNumber>1</CollectionNumber>
                    <Title>Test Movie</Title>
                    <ProductionYear>2023</ProductionYear>
                </DVD>
            </Collection>';

        $file = UploadedFile::fake()->createWithContent('data.xml', $xmlContent);

        $response = $this->actingAs($this->admin)->post('/admin/import', [
            'xml_file' => $file,
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('movies', [
            'id' => 1,
            'title' => 'Test Movie',
            'year' => 2023,
        ]);
    }

    private function upload(string $xml, array $extra = [])
    {
        $file = UploadedFile::fake()->createWithContent('data.xml', $xml);

        return $this->actingAs($this->admin)->post('/admin/import', ['xml_file' => $file] + $extra);
    }

    private function dvd(int $no, string $title, string $inner = ''): string
    {
        return "<DVD><ID>ID{$no}</ID><CollectionNumber>{$no}</CollectionNumber><Title>{$title}</Title>{$inner}</DVD>";
    }

    public function test_import_maps_physical_collection_fields()
    {
        Storage::fake('local');

        $inner = '<CollectionType>Owned</CollectionType>
            <Edition>Steelbook</Edition>
            <MediaTypes><DVD>false</DVD><HDDVD>false</HDDVD><BluRay>true</BluRay><UltraHD>true</UltraHD></MediaTypes>
            <Regions><Region>B</Region><Region>2</Region></Regions>
            <Discs><Disc><Location>Regal 3</Location><Slot>12</Slot></Disc></Discs>
            <PurchaseInfo><Price DenominationType="EUR">19.99</Price><Place>Amazon</Place><Date>2015-03-12</Date></PurchaseInfo>';

        $this->upload('<Collection>'.$this->dvd(7, 'Test', $inner).'</Collection>')->assertSessionHas('success');

        $this->assertDatabaseHas('movies', [
            'id' => 7,
            'collection_no' => 7,
            'collection_type' => 'Film',
            'tag' => '4K',
            'edition' => 'Steelbook',
            'region_code' => 'B,2',
            'disc_location' => 'Regal 3 / 12',
            'purchase_price' => 19.99,
        ]);
        $this->assertSame('2015-03-12', Movie::find(7)->purchase_date->format('Y-m-d'));
    }

    public function test_partial_import_keeps_other_movies_visible()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->dvd(1, 'Eins').'</Collection>');
        $this->upload('<Collection>'.$this->dvd(2, 'Zwei').'</Collection>');

        $this->assertDatabaseHas('movies', ['id' => 1, 'is_deleted' => false]);
        $this->assertDatabaseHas('movies', ['id' => 2, 'is_deleted' => false]);
    }

    public function test_full_sync_hides_movies_missing_from_file()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->dvd(1, 'Eins').'</Collection>');
        $this->upload('<Collection>'.$this->dvd(2, 'Zwei').'</Collection>', ['full_sync' => '1']);

        $this->assertDatabaseHas('movies', ['id' => 1, 'is_deleted' => true]);
        $this->assertDatabaseHas('movies', ['id' => 2, 'is_deleted' => false]);
    }

    public function test_reimport_keeps_series_and_existing_values()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->dvd(3, 'Serie', '<Edition>Erstauflage</Edition>').'</Collection>');
        Movie::where('id', 3)->update(['collection_type' => 'Serie']);

        $this->upload('<Collection>'.$this->dvd(3, 'Serie').'</Collection>');

        $this->assertDatabaseHas('movies', ['id' => 3, 'collection_type' => 'Serie', 'edition' => 'Erstauflage']);
    }

    public function test_import_maps_purchase_place()
    {
        Storage::fake('local');

        $inner = '<PurchaseInfo><Price>9.99</Price><Place>Saturn</Place><Date>2020-01-02</Date></PurchaseInfo>';
        $this->upload('<Collection>'.$this->dvd(4, 'Kauf', $inner).'</Collection>')->assertSessionHas('success');

        $this->assertDatabaseHas('movies', ['id' => 4, 'purchase_place' => 'Saturn']);
    }

    private function wish(string $id, string $title, string $type = 'Wish List'): string
    {
        return "<DVD><ID>{$id}</ID><CollectionNumber></CollectionNumber><CollectionType>{$type}</CollectionType><Title>{$title}</Title><ProductionYear>2024</ProductionYear></DVD>";
    }

    public function test_wish_list_and_ordered_titles_land_in_lists()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->wish('W1', 'Wunsch').$this->wish('O1', 'Bestellt', 'Ordered').'</Collection>')
            ->assertSessionHas('success');

        $this->assertDatabaseCount('movies', 0);

        $wish = MovieList::where('user_id', $this->admin->id)->where('name', 'Wunschliste')->firstOrFail();
        $this->assertSame(['Wunsch'], $wish->externalMovies->pluck('title')->all());
        $this->assertSame(2024, $wish->externalMovies->first()->year);

        $ordered = MovieList::where('user_id', $this->admin->id)->where('name', 'Bestellt')->firstOrFail();
        $this->assertSame(['Bestellt'], $ordered->externalMovies->pluck('title')->all());
    }

    public function test_reimport_does_not_duplicate_wishes()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->wish('W1', 'Wunsch').'</Collection>');
        $this->upload('<Collection>'.$this->wish('W1', 'Wunsch (neu)').'</Collection>');

        $this->assertSame(1, ExternalMovie::count());
        $this->assertSame(1, MovieList::where('name', 'Wunschliste')->count());
        $this->assertDatabaseHas('external_movies', ['cover_id' => 'W1', 'title' => 'Wunsch (neu)']);
    }

    public function test_bought_wish_moves_into_collection()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->wish('ID5', 'Endlich').'</Collection>');
        $this->upload('<Collection>'.$this->dvd(5, 'Endlich').'</Collection>');

        $this->assertDatabaseHas('movies', ['id' => 5, 'title' => 'Endlich']);
        $this->assertSame(0, ExternalMovie::count());
        $this->assertDatabaseMissing('list_items', ['item_type' => 'external']);
    }

    public function test_titles_without_number_and_unknown_type_are_skipped()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->wish('X1', 'Unbekannt', 'Loaned').'</Collection>');

        $this->assertSame(0, ExternalMovie::count());
        $this->assertSame(0, MovieList::count());
    }

    public function test_upload_limit_allows_files_above_8_mb()
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->create('big.xml', 9000);

        $response = $this->actingAs($this->admin)->post('/admin/import', ['xml_file' => $file]);

        $response->assertSessionDoesntHaveErrors('xml_file');
    }
}
