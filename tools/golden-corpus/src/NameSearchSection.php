<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\Support\BirthPlaceEraOrdering;

/**
 * (query, on, limit) -> search(): era-records in the order the package
 * returns them (most recent era first). A case whose order the
 * package's own ordering key does not fully determine is refused at
 * export time, because the Rust side could not reproduce a tie.
 */
final class NameSearchSection implements Section
{
    /** @var list<array{string, string|null, int|null}> */
    private const QUERIES = [
        ['roma', null, null],
        ['ROMA', null, null],
        ['RoMa', null, null],
        ['  roma  ', null, null],
        ['roma', '2000-01-01', null],
        ['roma', '1980-01-01', null],
        ['roma', null, 1],
        ['roma', null, 2],
        ['roma', null, 10],
        ['cerreto', null, null],
        ['abbadia cerreto', '1990-01-01', null],
        ['abbadia cerreto', '1995-01-01', null],
        ['abbadia cerreto', null, 1],
        // Accents folded, whatever the case or the accent of the query.
        ['calò', null, null],
        ['CALÒ', null, null],
        ['calo', null, null],
        ['cambiò', null, null],
        ['CAMBIO', null, null],
        ['rollières', null, null],
        ['rollieres', null, null],
        ['viganò certosino', null, null],
        ['VIGANO CERTOSINO', null, null],
        // The slash and the dot of a bilingual name are dropped when matching.
        ['felice', null, null],
        ['san felice', '1970-01-01', null],
        ['san felice', '1980-01-01', null],
        ["stati uniti d'america", null, null],
        ['STATI UNITI', null, null],
        ['antille olandesi', null, null],
        ['sovietica', null, null],
        ['hong kong', null, null],
        ['balbido', null, null],
        ['vigentino', null, null],
        ['vigentino', '1920-01-01', null],
        ['vigentino', '1923-10-13', null],
        ['vigentino', '1923-10-14', null],
        ['vigentino', '1930-01-01', null],
        ['San Felice/St. Felix', null, null],
        // No match.
        ['zzzzzz', null, null],
        ['roma', '1850-01-01', null],
        // Limit larger than the result, limit zero.
        ['hong kong', null, 5],
        ['roma', null, 0],
    ];

    public function __construct(private readonly FixtureDataset $dataset)
    {
    }

    public function name(): string
    {
        return 'name_search';
    }

    public function cases(): array
    {
        $repository = $this->dataset->repository();
        $cases = [];

        foreach (self::QUERIES as [$query, $on, $limit]) {
            $date = $on === null ? null : Records::parseDate($on);
            $results = $repository->search($query, $date, $limit);

            $this->assertOrderIsDetermined($query, $repository->search($query, $date), $limit);

            $cases[] = [
                'query' => $query,
                'on' => $on,
                'limit' => $limit,
                'results' => array_map(Records::birthPlace(...), $results),
            ];
        }

        return $cases;
    }

    /**
     * @param  list<\Robertogallea\CodiceFiscale\Contracts\BirthPlace>  $all  unlimited result
     */
    private function assertOrderIsDetermined(string $query, array $all, ?int $limit): void
    {
        // The first $limit results, plus the next one: a tie across the cut
        // decides which record is kept.
        $relevant = array_slice($all, 0, $limit === null ? null : $limit + 1);

        for ($i = 1; $i < count($relevant); $i++) {
            if (BirthPlaceEraOrdering::compare($relevant[$i - 1], $relevant[$i]) === 0) {
                throw new \RuntimeException("Name search \"{$query}\" ties on the package's ordering key; pick a query whose order is determined.");
            }
        }
    }
}
