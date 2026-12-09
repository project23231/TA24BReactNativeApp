<?php

namespace Database\Seeders;

use App\Models\Genre;
use App\Models\Movie;
use Illuminate\Database\Seeder;

class MovieSeeder extends Seeder
{
    public function run(?array $metadata = null): void
    {
        $movies = require database_path('data/movies.php');
        $metadata ??= require database_path('data/movie-metadata.php');
        $posters = require database_path('data/movie-posters.php');
        $trailers = require database_path('data/movie-trailers.php');
        $genreIds = Genre::pluck('id', 'name');

        foreach ($movies as [$title, $year, $ageRating, $genres, $description]) {
            [, $releaseDate, $duration] = $metadata[$title];
            // Match the old January 1 placeholder and the imported date by release year.
            $movie = Movie::whereBetween('release_date', ["{$year}-01-01", "{$year}-12-31"])
                ->firstOrNew(['title' => $title], [
                    'description' => $description,
                    'age_rating' => $ageRating,
                ]);
            $movie->fill([
                'release_date' => $releaseDate,
                'duration_minutes' => $duration,
            ]);
            if (blank($movie->poster_url)) {
                $movie->poster_url = $posters[$title] ?? null;
            }
            if (blank($movie->trailer_url)) {
                $movie->trailer_url = $trailers[$title] ?? null;
            }
            $movie->save();

            $movie->genres()->syncWithoutDetaching(
                collect($genres)->map(fn (string $name) => $genreIds[$name]
                    ?? Genre::firstOrCreate(['name' => $name])->id)->all(),
            );
        }
    }
}
