<?php

namespace GoldenCorpus;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\Foundation\Application;
use Robertogallea\CodiceFiscale\Contracts\BirthPlace;
use Robertogallea\CodiceFiscale\Contracts\BirthPlaceRepository;
use Robertogallea\CodiceFiscale\Data\BirthPlaceCode;
use Robertogallea\CodiceFiscale\Data\ForeignBirthPlace;
use Robertogallea\CodiceFiscale\Laravel\BirthPlaces\Models\ForeignCountry;
use Robertogallea\CodiceFiscale\Laravel\BirthPlaces\Models\Municipality;
use Robertogallea\CodiceFiscale\Laravel\CodiceFiscaleServiceProvider;

/**
 * The repository every domain case runs against: the package's own
 * `codice-fiscale:update-places` command run on this repo's recorded
 * fixture files (HTTP faked, in-memory SQLite), so every record comes
 * out of the real importers in their real priority order.
 */
final class FixtureDataset
{
    /** Role => path relative to the repository root. */
    public const FIXTURES = [
        'anpr_comuni' => 'tests/Fixtures/anpr_comuni_sample.csv',
        'istat_suppressed_comuni' => 'tests/Fixtures/istat_comuni_soppressi_sample.json',
        'maeci_stati_esteri' => 'tests/Fixtures/tabella_2_statiesteri_sample.xlsx',
        'istat_historical_countries' => 'tests/Fixtures/istat_storico_paesi_esteri_sample.json',
    ];

    /** The retired-code fixed list is source code, not a fixture file. */
    public const FIXED_LISTS = [
        'retired_codes' => 'src/Data/RetiredBirthPlaces.php',
    ];

    private function __construct(
        private readonly string $root,
        private readonly BirthPlaceRepository $repository,
    ) {
    }

    public static function build(string $root): self
    {
        $app = Application::create(
            basePath: null,
            options: ['extra' => ['providers' => [InMemoryDatabaseProvider::class, CodiceFiscaleServiceProvider::class]]],
        );

        self::fakeSources($root);

        $app->make(Kernel::class)->call('codice-fiscale:update-places');

        return new self($root, $app->make(BirthPlaceRepository::class));
    }

    public function repository(): BirthPlaceRepository
    {
        return $this->repository;
    }

    /**
     * Every record the import produced: domestic before foreign, then
     * by code, then by era start.
     *
     * @return list<BirthPlace>
     */
    public function records(): array
    {
        $codes = [
            ...Municipality::query()->distinct()->pluck('code')->all(),
            ...ForeignCountry::query()->distinct()->pluck('code')->all(),
        ];

        $records = [];
        foreach ($codes as $code) {
            array_push($records, ...$this->repository->eras(BirthPlaceCode::from($code)));
        }

        usort($records, static fn (BirthPlace $a, BirthPlace $b): int => [$a instanceof ForeignBirthPlace, $a->code()->value(), $a->validFrom()]
            <=> [$b instanceof ForeignBirthPlace, $b->code()->value(), $b->validFrom()]);

        return $records;
    }

    /**
     * The fixture files the Rust side copies and rebuilds the dataset from.
     *
     * @return list<array{role: string, path: string, sha256: string}>
     */
    public function fixtures(): array
    {
        return $this->describe(self::FIXTURES);
    }

    /**
     * Fixed lists that live in the package's source, not in a fixture file.
     *
     * @return list<array{role: string, path: string, sha256: string}>
     */
    public function fixedLists(): array
    {
        return $this->describe(self::FIXED_LISTS);
    }

    /**
     * @param  array<string, string>  $paths  role => repository-relative path
     * @return list<array{role: string, path: string, sha256: string}>
     */
    private function describe(array $paths): array
    {
        $files = [];
        foreach ($paths as $role => $path) {
            $files[] = ['role' => $role, 'path' => $path, 'sha256' => (string) hash_file('sha256', $this->root.'/'.$path)];
        }

        return $files;
    }

    /** Serves each fixture the way its upstream source would; nothing else may be requested. */
    private static function fakeSources(string $root): void
    {
        $read = static fn (string $role): string => (string) file_get_contents($root.'/'.self::FIXTURES[$role]);

        Http::preventStrayRequests();
        Http::fake([
            'anagrafenazionale.interno.it/*ANPR_archivio_comuni.csv' => Http::response($read('anpr_comuni')),
            'anagrafenazionale.interno.it/*tabella_2_statiesteri.xlsx' => Http::response($read('maeci_stati_esteri')),
            'situas.istat.it/ShibO2Module/api/Report/Spool/*' => self::pagedReport($read('istat_suppressed_comuni')),
            'situas-servizi.istat.it/*pfun=469*' => Http::response($read('istat_historical_countries')),
        ]);
    }

    /** Serves a {"resultset": [...]} file page by page, as the Situas endpoint does. */
    private static function pagedReport(string $resultsetJson): \Closure
    {
        $rows = json_decode($resultsetJson, true, flags: JSON_THROW_ON_ERROR)['resultset'];

        return static function (Request $request) use ($rows) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $pageSize = (int) $query['PageSize'];
            $body = array_slice($rows, ((int) $query['PageNum'] - 1) * $pageSize, $pageSize);

            return Http::response(json_encode(['label' => [], 'totalRows' => count($rows), 'body' => $body]));
        };
    }
}
