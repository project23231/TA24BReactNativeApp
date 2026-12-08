<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class WikidataFilmMetadata
{
    /**
     * @param  array<string, array{string, string, int}>  $catalog
     * @return array<string, array{string, string, int}>
     */
    public function refresh(array $catalog): array
    {
        $caBundle = config('services.wikidata.ca_bundle');
        $ids = implode(' ', array_map(fn (string $id): string => 'wd:'.$id, array_column($catalog, 0)));
        $query = <<<SPARQL
            SELECT DISTINCT ?film ?date ?minutes WHERE {
              {
                VALUES ?film { {$ids} }
                ?film p:P577 ?statement .
                ?statement psv:P577 ?value ; wikibase:rank ?rank .
                ?value wikibase:timeValue ?date ; wikibase:timePrecision 11 .
                FILTER(?rank != wikibase:DeprecatedRank)
              } UNION {
                VALUES ?film { {$ids} }
                ?film p:P2047 ?statement .
                ?statement psv:P2047 ?value ; wikibase:rank ?rank .
                ?value wikibase:quantityAmount ?minutes ; wikibase:quantityUnit wd:Q7727 .
                FILTER(?rank != wikibase:DeprecatedRank)
              }
            }
            SPARQL;

        $rows = Http::acceptJson()
            ->withUserAgent('KinoshkaCinemaCatalog/1.0 (educational film catalog)')
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['verify' => is_string($caBundle) && $caBundle !== '' ? $caBundle : true])
            ->get('https://query.wikidata.org/sparql', ['query' => $query, 'format' => 'json'])
            ->throw()
            ->json('results.bindings');

        if (! is_array($rows) || $rows === []) {
            throw new RuntimeException('Wikidata did not return film metadata.');
        }

        $films = collect($rows)->groupBy('film.value');
        foreach ($catalog as $title => [$id, $date, $minutes]) {
            $film = $films->get('http://www.wikidata.org/entity/'.$id, collect());
            $year = substr($date, 0, 4);
            $dates = $film->pluck('date.value')
                ->filter(fn (?string $value): bool => str_starts_with($value ?? '', $year.'-'))
                ->sort();
            $runtimes = $film->pluck('minutes.value')
                ->map(fn (?string $value): int => (int) $value)
                ->filter(fn (int $value): bool => $value > 0)
                ->sort();

            $catalog[$title] = [
                $id,
                substr($dates->first() ?? $date, 0, 10),
                $runtimes->containsStrict($minutes) ? $minutes : ($runtimes->first() ?? $minutes),
            ];
        }

        return $catalog;
    }
}
