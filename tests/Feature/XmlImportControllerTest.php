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
            <DistTrait>Steelbook</DistTrait>
            <MediaTypes><DVD>false</DVD><HDDVD>false</HDDVD><BluRay>true</BluRay><UltraHD>true</UltraHD></MediaTypes>
            <Regions><Region>B</Region><Region>2</Region></Regions>
            <Discs><Disc><Location>Regal 3</Location><Slot>12</Slot></Disc></Discs>
            <PurchaseInfo>
              <PurchasePrice DenominationType="EUR" DenominationDesc="Europe (Euro)" FormattedValue="€19,99">19.99</PurchasePrice>
              <PurchasePlace>Amazon</PurchasePlace>
              <PurchasePlaceType/>
              <PurchasePlaceWebsite/>
              <PurchaseDate>2015-03-12</PurchaseDate>
            </PurchaseInfo>';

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
            'purchase_currency' => 'EUR',
            'purchase_place' => 'Amazon',
        ]);
        $this->assertSame('2015-03-12', Movie::find(7)->purchase_date->format('Y-m-d'));
    }

    public function test_import_maps_studios_and_label()
    {
        Storage::fake('local');

        $inner = '<Studios><Studio>Paramount Pictures</Studio><Studio>Golar Productions</Studio><Studio>Impact Pictures</Studio></Studios>
            <MediaCompanies><MediaCompany>Paramount Home Entertainment</MediaCompany></MediaCompanies>';
        $this->upload('<Collection>'.$this->dvd(12, 'Event Horizon', $inner).'</Collection>')->assertSessionHas('success');

        $movie = Movie::find(12);
        $this->assertSame(['Paramount Pictures', 'Golar Productions', 'Impact Pictures'], $movie->studios->pluck('name')->all());
        $this->assertSame('Paramount Home Entertainment', $movie->media_company);

        // Ein Re-Import ohne Studios leert die vorhandenen nicht
        $this->upload('<Collection>'.$this->dvd(12, 'Event Horizon').'</Collection>');
        $this->assertCount(3, $movie->fresh()->studios);
    }

    public function test_import_keeps_tmdb_studios_when_linking()
    {
        Storage::fake('local');
        $existing = Movie::factory()->create(['title' => 'Inception', 'year' => 2010, 'tmdb_id' => 27205, 'user_id' => $this->admin->id]);
        \App\Models\Studio::syncFor($existing, ['Legendary Pictures', 'Syncopy']);

        $inner = '<ProductionYear>2010</ProductionYear><Studios><Studio>Warner Bros.</Studio></Studios>';
        $this->upload('<Collection>'.$this->dvd(13, 'Inception', $inner).'</Collection>');

        $this->assertSame(['Legendary Pictures', 'Syncopy'], $existing->fresh()->studios->pluck('name')->all());
    }

    public function test_import_keeps_currency_of_purchase_price()
    {
        Storage::fake('local');

        $inner = '<PurchaseInfo><PurchasePrice DenominationType="USD" FormattedValue="$24,99">24.99</PurchasePrice><PurchaseDate>2019-05-01</PurchaseDate></PurchaseInfo>';
        $this->upload('<Collection>'.$this->dvd(8, 'Import', $inner).'</Collection>')->assertSessionHas('success');

        $movie = Movie::find(8);
        $this->assertSame('USD', $movie->purchase_currency);
        $this->assertSame('24,99 $', $movie->formattedPurchasePrice());
        $this->assertSame('2019-05-01', $movie->purchase_date->format('Y-m-d'));
    }

    public function test_import_ignores_zero_price_and_defaults_to_euro()
    {
        Storage::fake('local');

        $zero = '<PurchaseInfo><PurchasePrice DenominationType="USD" FormattedValue="$0,00">0</PurchasePrice></PurchaseInfo>';
        $plain = '<PurchaseInfo><PurchasePrice>9.99</PurchasePrice></PurchaseInfo>';
        $this->upload('<Collection>'.$this->dvd(10, 'Null', $zero).$this->dvd(11, 'Ohne', $plain).'</Collection>');

        $this->assertDatabaseHas('movies', ['id' => 10, 'purchase_price' => null, 'purchase_currency' => null]);
        $this->assertDatabaseHas('movies', ['id' => 11, 'purchase_currency' => 'EUR']);
        $this->assertSame('9,99 €', Movie::find(11)->formattedPurchasePrice());
    }

    public function test_import_takes_gift_name_but_not_contact_data()
    {
        Storage::fake('local');

        $gift = '<PurchaseInfo><ReceivedAsGift>true</ReceivedAsGift>'
            .'<GiftFrom FirstName="Erika" LastName="Musterfrau" EmailAddress="erika@example.invalid" PhoneNumber="0000-000000"/></PurchaseInfo>';
        $nameless = '<PurchaseInfo><ReceivedAsGift>true</ReceivedAsGift><GiftFrom FirstName="" LastName=""/></PurchaseInfo>';
        $this->upload('<Collection>'.$this->dvd(20, 'Geschenkt', $gift).$this->dvd(21, 'Ohne Name', $nameless).'</Collection>');

        $movie = Movie::find(20);
        $this->assertTrue($movie->received_as_gift);
        $this->assertSame('Erika Musterfrau', $movie->gift_from);
        $this->assertStringNotContainsString('example.invalid', json_encode($movie->getAttributes()));
        $this->assertStringNotContainsString('0000-000000', json_encode($movie->getAttributes()));
        $this->assertDatabaseHas('movies', ['id' => 21, 'received_as_gift' => true, 'gift_from' => null]);

        // Re-Import ohne ReceivedAsGift laesst die Angabe stehen, "false" entfernt sie
        $this->upload('<Collection>'.$this->dvd(20, 'Geschenkt').'</Collection>');
        $this->assertSame('Erika Musterfrau', $movie->fresh()->gift_from);
        $this->upload('<Collection>'.$this->dvd(20, 'Geschenkt', '<PurchaseInfo><ReceivedAsGift>false</ReceivedAsGift></PurchaseInfo>').'</Collection>');
        $this->assertDatabaseHas('movies', ['id' => 20, 'received_as_gift' => false, 'gift_from' => null]);
    }

    public function test_full_profiler_entry_imports_purchase_and_ownership_fields()
    {
        Storage::fake('local');

        // Echter DVD-Profiler-Aufbau, Windows-1252 wie der Export selbst
        $xml = file_get_contents(base_path('tests/Fixtures/dvdprofiler/full-entry.xml'));
        $this->upload($xml)->assertSessionHas('success');

        $movie = Movie::where('dvdprofiler_id', '4012345678901.5')->firstOrFail();
        $this->assertSame('4-012345-678901', $movie->upc);
        $this->assertSame('Steelbook', $movie->case_type);
        $this->assertSame('24,99 €', $movie->formattedSrp());
        $this->assertSame(2, $movie->count_as);
        $this->assertSame('https://amazon.de', $movie->purchase_place_url);
        $this->assertSame('Limited Steelbook Edition', $movie->edition);
        $this->assertSame('Erika Musterfrau', $movie->gift_from);

        // Kontaktdaten des Schenkenden landen nirgends in der Zeile
        $row = json_encode(\DB::table('movies')->where('id', $movie->id)->first());
        $this->assertStringNotContainsString('example.invalid', $row);
        $this->assertStringNotContainsString('0000-000000', $row);
    }

    public function test_full_profiler_entry_imports_film_technical_and_crew_details()
    {
        Storage::fake('local');

        $xml = file_get_contents(base_path('tests/Fixtures/dvdprofiler/full-entry.xml'));
        $this->upload($xml)->assertSessionHas('success');

        $movie = Movie::where('dvdprofiler_id', '4012345678901.5')->firstOrFail();
        $this->assertSame('Science-Fiction, Horror, Suspense/Thriller', $movie->genre);
        $this->assertSame('Event Horizon - Am Rande des Universums', $movie->original_title);
        $this->assertSame('United States, United Kingdom, Germany', $movie->countries);
        $this->assertSame('2008-11-04', $movie->release_date->format('Y-m-d'));
        $this->assertSame('Paul W.S. Anderson', $movie->director);

        $d = $movie->profiler_details;
        $this->assertSame('2.35', $d['video']['aspect_ratio']);
        $this->assertSame('PAL', $d['video']['standard']);
        $this->assertTrue($d['video']['anamorphic']);
        $this->assertSame(['color'], $d['video']['colors']);
        $this->assertSame(['SceneAccess', 'Commentary', 'Trailer', 'DeletedScenes', 'MakingOf'], $d['features']['list']);
        $this->assertSame('Original Filmposter im A2 Format', $d['features']['other']);
        $this->assertCount(4, $d['audio']);
        $this->assertSame(['content' => 'German', 'format' => 'DTS', 'channels' => '5.1'], $d['audio'][2]);
        $this->assertSame(['English', 'German', 'Commentary', 'Turkish'], $d['subtitles']);
        $this->assertCount(2, $d['discs']);
        $this->assertSame('Bonus Materials', $d['discs'][1]['description']);
        $this->assertSame('FSK-16', $d['rating']);
        $this->assertSame(['film' => 8, 'video' => 7, 'audio' => 9, 'extras' => 6], $d['review']);

        // Crew in Exportreihenfolge, mit Untergruppen aus <Divider>
        $this->assertCount(54, $d['crew']);
        $this->assertSame(['name' => 'Paul W.S. Anderson', 'type' => 'Direction', 'job' => 'Director', 'credited_as' => 'Paul Anderson'], $d['crew'][0]);
        $sibley = collect($d['crew'])->firstWhere('name', 'Amber Sibley');
        $this->assertSame('Animated Extras', $sibley['group']);
        $this->assertArrayNotHasKey('group', collect($d['crew'])->firstWhere('name', 'Kenny Crouch'));

        // Leere Bloecke ergeben keine Eintraege, Loaned=false keinen Verleih
        $this->assertArrayNotHasKey('loan', $d);
        $this->assertArrayNotHasKey('tags', $d);
        $this->assertNull($movie->notes);
    }

    public function test_personal_profiler_blocks_are_imported_without_contact_data()
    {
        Storage::fake('local');

        $person = 'FirstName="Anna" LastName="Beispiel" EmailAddress="anna@example.invalid" PhoneNumber="0000-111111"';
        $inner = '<Notes>Erste Zeile&lt;br&gt;&lt;b&gt;Zweite&lt;/b&gt; Zeile</Notes>
            <Tags><Tag Name="Favorit" FullName="Sammlung/Favorit"/><Tag Name="Horror" FullName="Horror"/></Tags>
            <EasterEggs>Im Menue links druecken</EasterEggs>
            <Events>
              <Event><EventType>Watched</EventType><Timestamp>2020-03-12T20:00:00.000Z</Timestamp><Note>Kino-Abend</Note><User '.$person.'/></Event>
              <Event><EventType>Borrowed</EventType><Timestamp>2021-01-02T00:00:00.000Z</Timestamp><User '.$person.'/></Event>
            </Events>
            <LoanInfo><Loaned>true</Loaned><Due>2021-02-01</Due><User '.$person.'/></LoanInfo>
            <MyLinks><UserLinks>
              <LinkItem URL="https://example.org/film" Description="Offizielle Seite" Category="Official Websites"/>
              <LinkItem URL="javascript:alert(1)" Description="Boese"/>
            </UserLinks></MyLinks>';
        $this->upload('<Collection>'.$this->dvd(40, 'Persoenlich', $inner).'</Collection>');

        $movie = Movie::find(40);
        $this->assertSame("Erste Zeile\nZweite Zeile", $movie->notes);
        $d = $movie->profiler_details;
        $this->assertSame(['Sammlung/Favorit', 'Horror'], $d['tags']);
        $this->assertSame('Im Menue links druecken', $d['easter_eggs']);
        $this->assertSame(['type' => 'Watched', 'date' => '2020-03-12', 'note' => 'Kino-Abend', 'with' => 'Anna Beispiel'], $d['events'][0]);
        $this->assertSame(['loaned' => true, 'to' => 'Anna Beispiel', 'due' => '2021-02-01'], $d['loan']);
        $this->assertSame([['url' => 'https://example.org/film', 'description' => 'Offizielle Seite', 'category' => 'Official Websites']], $d['links']);

        $row = json_encode(\DB::table('movies')->where('id', 40)->first());
        $this->assertStringNotContainsString('example.invalid', $row);
        $this->assertStringNotContainsString('0000-111111', $row);
    }

    public function test_reimport_keeps_details_blocks_missing_from_export_and_clears_empty_ones()
    {
        Storage::fake('local');

        $first = '<Subtitles><Subtitle>German</Subtitle></Subtitles><Tags><Tag Name="Alt"/></Tags>'
            .'<LoanInfo><Loaned>true</Loaned></LoanInfo><Notes>Alt</Notes><OriginalTitle>Original</OriginalTitle>';
        $this->upload('<Collection>'.$this->dvd(41, 'Wieder', $first).'</Collection>');

        // Zweiter Export: Untertitel fehlen ganz, Tags leer, nicht mehr verliehen, keine Notizen-Angabe
        $second = '<Tags/><LoanInfo><Loaned>false</Loaned></LoanInfo>';
        $this->upload('<Collection>'.$this->dvd(41, 'Wieder', $second).'</Collection>');

        $movie = Movie::find(41);
        $this->assertSame(['German'], $movie->profiler_details['subtitles']);
        $this->assertArrayNotHasKey('tags', $movie->profiler_details);
        $this->assertArrayNotHasKey('loan', $movie->profiler_details);
        $this->assertSame('Alt', $movie->notes);
        $this->assertSame('Original', $movie->original_title);
    }

    public function test_all_profiler_standard_currencies_are_recognised()
    {
        Storage::fake('local');

        $price = fn (string $attrs, string $value = '1500') => '<PurchaseInfo><PurchasePrice '.$attrs.'>'.$value.'</PurchasePrice></PurchaseInfo>';
        $this->upload('<Collection>'
            .$this->dvd(50, 'Yen', $price('DenominationType="JPY" DenominationDesc="Japan (Yen)"'))
            // Ohne Code: Waehrung aus der Beschreibung
            .$this->dvd(51, 'Krone', $price('DenominationDesc="Sweden (Krona)"', '199.5'))
            .$this->dvd(52, 'Lira', $price('DenominationDesc="Turkey (1 million Lira)"', '25'))
            .$this->dvd(53, 'Bitcoin', $price('DenominationType="XBT" DenominationDesc="Bitcoin"', '0.25'))
            // Rundet auf 0 -> nicht als 0,00 uebernehmen
            .$this->dvd(54, 'Winzig', $price('DenominationType="BTC"', '0.0004'))
            .'</Collection>');

        $this->assertSame('1.500 ¥', Movie::find(50)->formattedPurchasePrice());
        $this->assertSame('199,50 SEK', Movie::find(51)->formattedPurchasePrice());
        $this->assertSame('25 TRL', Movie::find(52)->formattedPurchasePrice());
        $this->assertSame('0,25 BTC', Movie::find(53)->formattedPurchasePrice());
        $this->assertNull(Movie::find(54)->purchase_price);
        $this->assertNull(Movie::find(54)->purchase_currency);

        // Jede der 38 Standardwaehrungen hat einen Namen fuer das Formular
        $this->assertCount(38, Movie::CURRENCY_NAMES);
    }

    public function test_import_rejects_non_http_purchase_website_and_bad_count()
    {
        Storage::fake('local');

        $inner = '<CountAs>0</CountAs><PurchaseInfo><PurchasePlaceWebsite>javascript:alert(1)</PurchasePlaceWebsite></PurchaseInfo>';
        $this->upload('<Collection>'.$this->dvd(30, 'Boese', $inner).'</Collection>');

        $this->assertDatabaseHas('movies', ['id' => 30, 'purchase_place_url' => null, 'count_as' => null]);
        $this->assertNull(Movie::find(30)->purchasePlaceLink());
    }

    public function test_wish_priority_is_kept_for_wish_list_entries()
    {
        Storage::fake('local');

        $inner = '<CollectionType>Wish List</CollectionType><WishPriority>2</WishPriority>';
        $none = '<CollectionType>Wish List</CollectionType><WishPriority>0</WishPriority>';
        $this->upload('<Collection>'
            .'<DVD><ID>W1</ID><CollectionNumber>0</CollectionNumber><Title>Wunsch</Title>'.$inner.'</DVD>'
            .'<DVD><ID>W2</ID><CollectionNumber>0</CollectionNumber><Title>Egal</Title>'.$none.'</DVD>'
            .'</Collection>');

        $this->assertSame(2, \App\Models\ExternalMovie::where('cover_id', 'W1')->value('wish_priority'));
        $this->assertNull(\App\Models\ExternalMovie::where('cover_id', 'W2')->value('wish_priority'));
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

        $this->upload('<Collection>'.$this->dvd(3, 'Serie', '<DistTrait>Erstauflage</DistTrait>').'</Collection>');
        Movie::where('id', 3)->update(['collection_type' => 'Serie']);

        $this->upload('<Collection>'.$this->dvd(3, 'Serie').'</Collection>');

        $this->assertDatabaseHas('movies', ['id' => 3, 'collection_type' => 'Serie', 'edition' => 'Erstauflage']);
    }

    public function test_import_maps_purchase_place()
    {
        Storage::fake('local');

        $inner = '<PurchaseInfo><PurchasePrice>9.99</PurchasePrice><PurchasePlace>Saturn</PurchasePlace><PurchaseDate>2020-01-02</PurchaseDate></PurchaseInfo>';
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

    public function test_import_does_not_overwrite_tmdb_movie_holding_the_same_id()
    {
        Storage::fake('local');
        $heat = Movie::factory()->create(['id' => 5, 'title' => 'Heat', 'year' => 1995, 'tmdb_id' => 949, 'user_id' => $this->admin->id]);

        $this->upload('<Collection>'.$this->dvd(5, 'Alien', '<ProductionYear>1979</ProductionYear>').'</Collection>')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('movies', ['id' => 5, 'title' => 'Heat', 'dvdprofiler_id' => null]);
        $alien = Movie::where('dvdprofiler_id', 'ID5')->firstOrFail();
        $this->assertNotSame($heat->id, $alien->id);
        $this->assertSame('Alien', $alien->title);
        $this->assertSame(5, $alien->collection_no);
    }

    public function test_import_links_existing_tmdb_movie_instead_of_duplicating()
    {
        Storage::fake('local');
        $existing = Movie::factory()->create([
            'title' => 'Amélie', 'year' => 2001, 'tmdb_id' => 194,
            'overview' => 'Beschreibung aus TMDb', 'cover_id' => 'covers/tmdb.jpg',
            'user_id' => $this->admin->id,
        ]);

        $inner = '<ProductionYear>2001</ProductionYear><Overview>Text aus DVD Profiler</Overview><DistTrait>Steelbook</DistTrait>';
        $this->upload('<Collection>'.$this->dvd(40, 'amélie', $inner).'</Collection>')
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 mit vorhandenen Filmen verknüpft'));

        $this->assertSame(1, Movie::count());
        $existing->refresh();
        $this->assertSame('ID40', $existing->dvdprofiler_id);
        $this->assertSame('Beschreibung aus TMDb', $existing->overview);
        $this->assertSame('covers/tmdb.jpg', $existing->cover_id);
        $this->assertSame('Steelbook', $existing->edition);
        $this->assertSame(40, $existing->collection_no);
    }

    public function test_ambiguous_title_match_creates_new_movie()
    {
        Storage::fake('local');
        Movie::factory()->count(2)->create(['title' => 'Alien', 'year' => 1979, 'user_id' => $this->admin->id]);

        $this->upload('<Collection>'.$this->dvd(9, 'Alien', '<ProductionYear>1979</ProductionYear>').'</Collection>');

        $this->assertSame(3, Movie::count());
        $this->assertSame(1, Movie::whereNotNull('dvdprofiler_id')->count());
    }

    public function test_reimport_updates_by_dvdprofiler_id()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->dvd(3, 'Alt').'</Collection>');
        $this->upload('<Collection>'.$this->dvd(3, 'Neu').'</Collection>');

        $this->assertSame(1, Movie::count());
        $this->assertDatabaseHas('movies', ['dvdprofiler_id' => 'ID3', 'title' => 'Neu']);
    }

    public function test_full_sync_leaves_tmdb_movies_alone_and_sets_deleted_at()
    {
        Storage::fake('local');
        $tmdb = Movie::factory()->create(['title' => 'Nur TMDb', 'tmdb_id' => 1, 'user_id' => $this->admin->id]);

        $this->upload('<Collection>'.$this->dvd(1, 'Eins').$this->dvd(2, 'Zwei').'</Collection>');
        $this->upload('<Collection>'.$this->dvd(2, 'Zwei').'</Collection>', ['full_sync' => '1'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 nicht mehr enthaltene Filme gesperrt'));

        $this->assertDatabaseHas('movies', ['id' => $tmdb->id, 'is_deleted' => false]);
        $eins = Movie::where('dvdprofiler_id', 'ID1')->firstOrFail();
        $this->assertTrue((bool) $eins->is_deleted);
        $this->assertNotNull($eins->deleted_at);
        $this->assertDatabaseHas('movies', ['dvdprofiler_id' => 'ID2', 'is_deleted' => false]);
    }

    public function test_reimport_unlocks_movie_and_clears_deleted_at()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->dvd(1, 'Eins').'</Collection>');
        Movie::where('dvdprofiler_id', 'ID1')->update(['is_deleted' => true, 'deleted_at' => now()]);
        $this->upload('<Collection>'.$this->dvd(1, 'Eins').'</Collection>');

        $this->assertDatabaseHas('movies', ['dvdprofiler_id' => 'ID1', 'is_deleted' => false, 'deleted_at' => null]);
    }

    public function test_tmdb_cast_is_kept_when_linking()
    {
        Storage::fake('local');
        $movie = Movie::factory()->create(['title' => 'Heat', 'year' => 1995, 'tmdb_id' => 949, 'user_id' => $this->admin->id]);
        $actor = \App\Models\Actor::factory()->create(['first_name' => 'Al', 'last_name' => 'Pacino']);
        $movie->actors()->attach($actor->id);

        $inner = '<ProductionYear>1995</ProductionYear><Actors><Actor FirstName="Jemand" LastName="Anderes" Role="X"/></Actors>';
        $this->upload('<Collection>'.$this->dvd(7, 'Heat', $inner).'</Collection>');

        $this->assertSame([$actor->id], $movie->fresh()->actors()->pluck('actors.id')->all());
    }

    public function test_import_reads_actor_attributes_from_dvd_profiler()
    {
        Storage::fake('local');

        $inner = '<Actors><Actor FirstName="Sigourney" MiddleName="" LastName="Weaver" Role="Ripley"/><Actor FirstName="Tom" LastName="Skerritt" Role="Dallas"/></Actors>';
        $this->upload('<Collection>'.$this->dvd(8, 'Alien', $inner).'</Collection>');

        $movie = Movie::where('dvdprofiler_id', 'ID8')->firstOrFail();
        $this->assertEqualsCanonicalizing(['Weaver', 'Skerritt'], $movie->actors()->pluck('last_name')->all());
        $this->assertSame('Ripley', $movie->actors()->where('last_name', 'Weaver')->first()->pivot->role);
    }

    public function test_import_without_usable_actors_keeps_existing_cast()
    {
        Storage::fake('local');

        $this->upload('<Collection>'.$this->dvd(8, 'Alien', '<Actors><Actor FirstName="Sigourney" LastName="Weaver"/></Actors>').'</Collection>');
        $this->upload('<Collection>'.$this->dvd(8, 'Alien', '<Actors><Divider Caption="Gast"/></Actors>').'</Collection>');

        $this->assertSame(1, Movie::where('dvdprofiler_id', 'ID8')->firstOrFail()->actors()->count());
    }

    public function test_migration_backfills_dvdprofiler_id_from_cover_id()
    {
        $old = Movie::factory()->create(['cover_id' => '4010232012345.4', 'user_id' => $this->admin->id]);
        $tmdb = Movie::factory()->create(['cover_id' => 'covers/abc.jpg', 'user_id' => $this->admin->id]);

        $migration = require database_path('migrations/2026_12_08_130000_add_dvdprofiler_id_to_movies.php');
        $migration->up();

        $this->assertSame('4010232012345.4', $old->fresh()->dvdprofiler_id);
        $this->assertNull($tmdb->fresh()->dvdprofiler_id);
    }

    public function test_upload_limit_allows_files_above_8_mb()
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->create('big.xml', 9000);

        $response = $this->actingAs($this->admin)->post('/admin/import', ['xml_file' => $file]);

        $response->assertSessionDoesntHaveErrors('xml_file');
    }
}
