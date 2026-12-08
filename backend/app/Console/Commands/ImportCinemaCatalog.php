<?php

namespace App\Console\Commands;

use App\Models\Cinema;
use App\Models\Hall;
use App\Services\WikidataFilmMetadata;
use Database\Seeders\CinemaSeeder;
use Database\Seeders\MovieSeeder;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportCinemaCatalog extends Command
{
    protected $signature = 'cinema:import-catalog
        {--refresh-films : Get the latest film dates and runtimes from Wikidata}
        {--replace-demo-cinemas : Move the old Faker halls to real venues in the local demo database}';

    protected $description = 'Import the cinema and film catalog into the existing database';

    public function handle(WikidataFilmMetadata $wikidata): int
    {
        $replaceDemoCinemas = $this->option('replace-demo-cinemas');

        if ($replaceDemoCinemas && ! app()->isLocal()) {
            $this->error('Replacing Faker cinemas is available only in the local environment.');

            return self::FAILURE;
        }

        $metadata = require database_path('data/movie-metadata.php');
        if ($this->option('refresh-films')) {
            try {
                $metadata = $wikidata->refresh($metadata);
            } catch (HttpClientException|RuntimeException) {
                $this->error('Could not refresh film metadata from Wikidata. Run without --refresh-films to use the bundled catalog.');

                return self::FAILURE;
            }
        }

        $moved = DB::transaction(function () use ($metadata, $replaceDemoCinemas) {
            app(CinemaSeeder::class)->run();
            app(MovieSeeder::class)->run($metadata);

            return $replaceDemoCinemas ? $this->replaceDemoCinemas() : 0;
        });

        $this->info("Catalog imported. Replaced {$moved} Faker cinemas.");

        return self::SUCCESS;
    }

    private function replaceDemoCinemas(): int
    {
        $catalog = require database_path('data/cinemas.php');
        $venueIds = collect($catalog)->map(
            fn (array $venue): int => Cinema::where('name', $venue[0])
                ->where('city', $venue[1])
                ->firstOrFail()
                ->id,
        );

        // The old CinemaFactory added this suffix and HallSeeder used "Hall N".
        $demoCinemas = Cinema::whereLike('name', '% Cinema', caseSensitive: true)
            ->whereNotIn('id', $venueIds)
            ->with('halls')
            ->get()
            ->filter(fn (Cinema $cinema): bool => $cinema->halls->isNotEmpty()
                && $cinema->halls->every(fn (Hall $hall): bool => preg_match('/^Hall [1-3]$/D', $hall->name) === 1))
            ->values();

        foreach ($demoCinemas as $index => $cinema) {
            foreach ($cinema->halls as $hall) {
                $hall->update([
                    'cinema_id' => $venueIds[$index % $venueIds->count()],
                    'name' => "Demo hall #{$hall->id}",
                ]);
            }

            $cinema->delete();
        }

        return $demoCinemas->count();
    }
}
