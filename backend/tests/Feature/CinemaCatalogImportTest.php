<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use App\Models\Seat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CinemaCatalogImportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_repeated_import_backfills_posters_without_duplicating_catalog_entries(): void
    {
        Http::preventStrayRequests();

        $flow = Movie::factory()->create(['title' => 'Flow', 'release_date' => '2024-01-01']);
        $customPoster = 'https://example.com/past-lives.jpg';
        $customTrailer = 'https://example.com/past-lives-trailer';
        $pastLives = Movie::factory()->create([
            'title' => 'Past Lives',
            'release_date' => '2023-01-01',
            'poster_url' => $customPoster,
            'trailer_url' => $customTrailer,
        ]);
        $posters = require database_path('data/movie-posters.php');
        $trailers = require database_path('data/movie-trailers.php');
        $venues = require database_path('data/cinemas.php');

        $this->artisan('cinema:import-catalog')->assertSuccessful();
        $genreIds = $flow->genres()->pluck('genres.id')->sort()->values()->all();
        $this->artisan('cinema:import-catalog')->assertSuccessful();

        $this->assertSame($genreIds, $flow->genres()->pluck('genres.id')->sort()->values()->all());
        $this->assertNotEmpty($genreIds);
        $this->assertDatabaseCount('movies', count($posters));
        $this->assertDatabaseCount('cinemas', count($venues));
        $posters['Past Lives'] = $customPoster;
        $this->assertEquals($posters, Movie::pluck('poster_url', 'title')->all());
        $trailers['Past Lives'] = $customTrailer;
        $this->assertEquals($trailers, Movie::whereNotNull('trailer_url')->pluck('trailer_url', 'title')->all());
        $this->assertDatabaseHas('movies', ['id' => $pastLives->id, 'poster_url' => $customPoster, 'trailer_url' => $customTrailer]);
        $this->getJson("/api/movies/{$flow->id}")->assertOk()
            ->assertJsonPath('data.release_date', '2024-05-22')
            ->assertJsonPath('data.poster_url', $posters['Flow'])
            ->assertJsonPath('data.trailer_url', $trailers['Flow']);

        $alien = Movie::where('title', 'Alien')->sole();
        $this->getJson("/api/movies/{$alien->id}")->assertOk()
            ->assertJsonPath('data.trailer_url', null);
    }

    public function test_local_import_replaces_faker_venue_and_keeps_screening_and_booked_seat(): void
    {
        $this->app->instance('env', 'local');
        $oldCinema = Cinema::factory()->create(['name' => 'Faker Demo Cinema']);
        $hall = Hall::factory()->for($oldCinema)->create(['name' => 'Hall 1']);
        $independentCinema = Cinema::factory()->create(['name' => 'Independent Cinema']);
        Hall::factory()->for($independentCinema)->create(['name' => 'Main auditorium']);
        $screening = Screening::factory()->for($hall)->create([
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(2),
            'price' => '8.50',
        ]);
        $seat = Seat::factory()->for($hall)->create();
        $order = $this->postJson("/api/screenings/{$screening->id}/bookings", [
            'email' => 'guest@example.com',
            'seat_ids' => [$seat->id],
            'price_cents' => 850,
        ])->assertCreated();
        $booking = $screening->bookings()->sole();
        $ticket = $booking->tickets()->sole();

        $this->artisan('cinema:import-catalog --replace-demo-cinemas')->assertSuccessful();
        $this->artisan('cinema:import-catalog --replace-demo-cinemas')
            ->expectsOutput('Catalog imported. Replaced 0 Faker cinemas.')
            ->assertSuccessful();

        $this->assertModelMissing($oldCinema);
        $this->assertModelExists($independentCinema);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'screening_id' => $screening->id]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'booking_id' => $booking->id, 'seat_id' => $seat->id]);
        $order->assertJsonPath('reference', 'KIN-'.$booking->id);
        $this->getJson("/api/screenings/{$screening->id}/checkout")->assertOk()
            ->assertJsonPath('screening.hall.id', $hall->id)
            ->assertJsonPath('screening.hall.cinema.name', 'Apollo Kino Plaza')
            ->assertJsonPath('screening.hall.cinema.address', 'Hobujaama 5')
            ->assertJsonPath('seats.0.available', false);
    }

    public function test_replacing_faker_venues_requires_the_local_environment(): void
    {
        $this->artisan('cinema:import-catalog --replace-demo-cinemas')->assertFailed();

        $this->assertDatabaseEmpty('cinemas');
        $this->assertDatabaseEmpty('movies');
    }

    public function test_online_import_reads_release_dates_and_runtimes_and_keeps_offline_values_when_missing(): void
    {
        $film = ['value' => 'http://www.wikidata.org/entity/Q125622088'];
        Http::preventStrayRequests();
        Http::fake([
            'https://query.wikidata.org/sparql*' => Http::response(['results' => ['bindings' => [
                ['film' => $film, 'date' => ['value' => '2024-11-12T00:00:00Z']],
                ['film' => $film, 'date' => ['value' => '2024-05-20T00:00:00Z']],
                ['film' => $film, 'date' => ['value' => '2023-11-01T00:00:00Z']],
                ['film' => $film, 'minutes' => ['value' => '81']],
            ]]]),
        ]);

        $this->artisan('cinema:import-catalog --refresh-films')->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => str_contains($request['query'], 'wd:Q125622088'));
        $this->assertDatabaseHas('movies', ['title' => 'Flow', 'release_date' => '2024-05-20', 'duration_minutes' => 81]);
        $this->assertDatabaseHas('movies', ['title' => 'Past Lives', 'release_date' => '2023-01-21', 'duration_minutes' => 106]);
    }

    public function test_wikidata_failure_leaves_the_existing_database_untouched(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://query.wikidata.org/sparql*' => Http::response([], 503)]);

        $this->artisan('cinema:import-catalog --refresh-films')->assertFailed();

        $this->assertDatabaseEmpty('cinemas');
        $this->assertDatabaseEmpty('movies');
    }
}
