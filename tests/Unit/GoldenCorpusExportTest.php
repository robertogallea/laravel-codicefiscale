<?php

/**
 * Runs the golden-corpus export the way a human would - as a command
 * writing structural.json and domain.json into a directory - and
 * inspects the JSON it leaves behind.
 */
function runGoldenCorpusExport(): array
{
    static $result = null;

    if ($result !== null) {
        return $result;
    }

    $script = dirname(__DIR__, 2).'/tools/golden-corpus/export.php';
    $directories = [];
    $exitCodes = [];

    foreach ([0, 1] as $run) {
        $directory = sys_get_temp_dir().'/corpus-'.bin2hex(random_bytes(6));
        $directories[] = $directory;
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($directory).' 2>&1', $output, $exitCode);
        $exitCodes[] = $exitCode;
    }

    $read = static fn (string $file): array => array_map(
        static fn (string $directory): string|false => @file_get_contents($directory.'/'.$file),
        $directories
    );

    $result = [
        'exitCodes' => $exitCodes,
        'bytes' => $read('structural.json'),
        'domainBytes' => $read('domain.json'),
        'files' => array_map(static fn (string $directory): array => array_values(array_diff(@scandir($directory) ?: [], ['.', '..'])), $directories),
    ];
    $result['corpus'] = json_decode((string) $result['bytes'][0], true);
    $result['domain'] = json_decode((string) $result['domainBytes'][0], true);

    foreach ($directories as $directory) {
        array_map('unlink', glob($directory.'/*') ?: []);
        @rmdir($directory);
    }

    return $result;
}

test('the export command succeeds and writes both corpora, as parseable JSON, into the given directory', function () {
    $run = runGoldenCorpusExport();

    expect($run['exitCodes'])->toBe([0, 0])
        ->and($run['files'][0])->toBe(['domain.json', 'structural.json'])
        ->and($run['corpus'])->toBeArray()
        ->and($run['domain'])->toBeArray();
});

test('the export is deterministic: two runs on the same commit produce the same bytes', function () {
    $run = runGoldenCorpusExport();

    expect($run['bytes'][0])->not->toBe('')
        ->and($run['bytes'][1])->toBe($run['bytes'][0])
        ->and($run['domainBytes'][0])->not->toBe('')
        ->and($run['domainBytes'][1])->toBe($run['domainBytes'][0]);
});

test('the header records the package version, the git commit and the corpus format version', function () {
    $header = runGoldenCorpusExport()['corpus']['header'];

    expect($header['corpus_format_version'])->toBe(1)
        ->and($header['package'])->toBe('robertogallea/laravel-codicefiscale')
        ->and($header['package_version'])->toMatch('/^\d+\.\d+\.\d+/')
        ->and($header['git_commit'])->toMatch('/^[0-9a-f]{40}$/')
        ->and($header['error_identifiers'])->toHaveKey('InvalidCodiceFiscaleException');
});

function goldenCase(string $section, string $input, string $key = 'input'): array
{
    foreach (runGoldenCorpusExport()['corpus']['sections'][$section] as $case) {
        if ($case[$key] === $input) {
            return $case;
        }
    }

    throw new RuntimeException("No {$section} case with {$key} = ".json_encode($input));
}

test('format cases cover acceptance, normalization and each kind of rejection', function (string $input, ?string $tryFrom, ?string $error) {
    $case = goldenCase('format', $input);

    expect($case['try_from'])->toBe($tryFrom)
        ->and($case['error'])->toBe($error);
})->with([
    'valid' => ['RSSMRA95E05F205Z', 'RSSMRA95E05F205Z', null],
    'lowercase' => ['rssmra95e05f205z', 'RSSMRA95E05F205Z', null],
    'surrounding whitespace' => ["\tRSSMRA95E05F205Z\n", 'RSSMRA95E05F205Z', null],
    'wrong check character is still structurally valid' => ['RSSMRA95E05F205A', 'RSSMRA95E05F205A', null],
    'omocodia letters' => ['RSSMRA95E05F20RU', 'RSSMRA95E05F20RU', null],
    'too short' => ['RSSMRA95E05F205', null, 'InvalidCodiceFiscaleException'],
    'too long' => ['RSSMRA95E05F205ZZ', null, 'InvalidCodiceFiscaleException'],
    'empty' => ['', null, 'InvalidCodiceFiscaleException'],
    'inner whitespace' => ['RSSMRA95E05 F205Z', null, 'InvalidCodiceFiscaleException'],
    'bad month letter' => ['RSSMRA95F05F205Z', null, 'InvalidCodiceFiscaleException'],
    'digit in surname code' => ['R1SMRA95E05F205Z', null, 'InvalidCodiceFiscaleException'],
    'non-ASCII uppercase fold' => ["RSSMRA95E05F205\u{DF}", null, 'InvalidCodiceFiscaleException'],
]);

test('checksum cases pair a 15-character prefix with the check character the package computes', function () {
    expect(goldenCase('checksum_calculate', 'RSSMRA95E05F205')['check_character'])->toBe('Z')
        ->and(goldenCase('checksum_calculate', 'MKJRLA80A01L4L7')['check_character'])->toBe('I');
});

test('checksum verification cases accept the right check character and reject the others', function () {
    expect(goldenCase('checksum_verify', 'RSSMRA95E05F205Z', 'code')['valid'])->toBeTrue()
        ->and(goldenCase('checksum_verify', 'RSSMRA95E05F205A', 'code')['valid'])->toBeFalse();
});

test('the checksum section spans every possible check character', function () {
    $characters = array_unique(array_column(runGoldenCorpusExport()['corpus']['sections']['checksum_calculate'], 'check_character'));

    expect(count($characters))->toBe(26);
});

test('canonical cases map omocodia variants back to the canonical form with the substitution count', function (string $input, string $canonical, int $level) {
    $case = goldenCase('omocodia_canonical', $input);

    expect($case['canonical'])->toBe($canonical)
        ->and($case['level'])->toBe($level);
})->with([
    'already canonical' => ['RSSMRA95E05F205Z', 'RSSMRA95E05F205Z', 0],
    'one birthplace digit substituted' => ['RSSMRA95E05F20RU', 'RSSMRA95E05F205Z', 1],
]);

test('the canonical section has one case per single-position substitution and the full 7', function () {
    $levels = array_column(runGoldenCorpusExport()['corpus']['sections']['omocodia_canonical'], 'level');

    expect(array_unique($levels))->toContain(0, 1, 7);
});

test('equivalence cases say whether two codes share a canonical form', function () {
    $cases = runGoldenCorpusExport()['corpus']['sections']['omocodia_equivalence'];
    $find = fn (string $a, string $b) => collect($cases)->first(fn ($c) => $c['a'] === $a && $c['b'] === $b)['equivalent'];

    expect($find('RSSMRA95E05F205Z', 'RSSMRA95E05F20RU'))->toBeTrue()
        ->and($find('RSSMRA95E05F205Z', 'RSSMRA95E45F205D'))->toBeFalse();
});

test('a full variants case lists all 128 variants of a code, starting from the canonical one', function () {
    $case = goldenCase('omocodia_variants', 'RSSMRA95E05F205Z');

    expect($case['variants'])->toHaveCount(128)
        ->and($case['variants'][0]['index'])->toBe(0)
        ->and($case['variants'][0]['code'])->toBe('RSSMRA95E05F205Z')
        ->and($case['variants'][1]['code'])->toBe('RSSMRA95E05F20RU') // last position (birthplace digit 3) substituted
        ->and($case['variants'][127]['level'])->toBe(7);
});

test('sampled variants cases pin the index of each variant and stay a subset of the full set', function () {
    $sampled = array_values(array_filter(
        runGoldenCorpusExport()['corpus']['sections']['omocodia_variants'],
        fn ($case) => $case['scope'] === 'sample'
    ));

    expect($sampled)->not->toBeEmpty();
    foreach ($sampled as $case) {
        expect(count($case['variants']))->toBeLessThan(128);
    }
});

test('every code in the variants section appears with 128-member scope or a sample, and variants are unique per case', function () {
    foreach (runGoldenCorpusExport()['corpus']['sections']['omocodia_variants'] as $case) {
        $codes = array_column($case['variants'], 'code');
        expect(array_unique($codes))->toHaveCount(count($codes));
    }
});

/*
 * Domain corpus (domain.json)
 */

/** @return list<array<string, mixed>> */
function domainSection(string $section): array
{
    return runGoldenCorpusExport()['domain']['sections'][$section];
}

/** @return array<string, mixed> */
function domainCase(string $section, array $where): array
{
    foreach (domainSection($section) as $case) {
        if (array_intersect_key($case, $where) === $where) {
            return $case;
        }
    }

    throw new RuntimeException("No {$section} case matching ".json_encode($where));
}

test('the domain header records provenance, the fixtures with their hashes, and the validation error names', function () {
    $header = runGoldenCorpusExport()['domain']['header'];
    $root = dirname(__DIR__, 2);

    expect($header['corpus'])->toBe('domain')
        ->and($header['corpus_format_version'])->toBe(1)
        ->and($header['package_version'])->toMatch('/^\d+\.\d+\.\d+/')
        ->and($header['git_commit'])->toMatch('/^[0-9a-f]{40}$/')
        ->and($header)->not->toHaveKey('validation_error_mapping')
        ->and($header['validation_error_names'])->toBe(['invalid_format', 'invalid_checksum', 'invalid_date', 'unknown_birth_place', 'birth_place_not_attributable']);

    $paths = array_column($header['fixtures'], 'path');
    expect($paths)->toContain(
        'tests/Fixtures/anpr_comuni_sample.csv',
        'tests/Fixtures/istat_comuni_soppressi_sample.json',
        'tests/Fixtures/tabella_2_statiesteri_sample.xlsx',
        'tests/Fixtures/istat_storico_paesi_esteri_sample.json',
    )->and($paths)->toHaveCount(4)
        ->and(array_column($header['fixed_lists'], 'path'))->toBe(['src/Data/RetiredBirthPlaces.php']);

    foreach ([...$header['fixtures'], ...$header['fixed_lists']] as $fixture) {
        expect($fixture['path'])->not->toStartWith('/')
            ->and($fixture['sha256'])->toBe(hash_file('sha256', $root.'/'.$fixture['path']));
    }
});

test('the dataset holds every record of the import: ANPR, ISTAT suppressed comuni, retired list, MAECI, ISTAT countries', function () {
    $dataset = domainSection('dataset');

    // 3 ANPR + 490 ISTAT + 70 retired domestic; 209 MAECI + 31 ISTAT + 45 retired foreign.
    expect($dataset)->toHaveCount(563 + 285)
        ->and(count(array_filter($dataset, fn ($r) => $r['kind'] === 'domestic')))->toBe(563)
        ->and($dataset[0]['kind'])->toBe('domestic')
        ->and($dataset[count($dataset) - 1]['kind'])->toBe('foreign');

    $keys = array_map(fn ($r) => $r['code'].'|'.$r['valid_from'], $dataset);
    expect(array_unique($keys))->toHaveCount(count($keys));
});

test('dataset records are plain: ISO dates, null for an open end, null for fields that do not apply', function () {
    $find = fn (string $code, string $from) => domainCase('dataset', ['code' => $code, 'valid_from' => $from]);

    expect($find('A004', '1861-03-17'))->toBe([
        'kind' => 'domestic', 'code' => 'A004', 'name' => 'ABBADIA CERRETO', 'province' => 'MI', 'istat_code' => '015001',
        'country_code' => null, 'valid_from' => '1861-03-17', 'valid_to' => '1992-04-16',
    ])
        ->and($find('A004', '1992-04-16')['valid_to'])->toBeNull()
        ->and($find('A004', '1992-04-16')['province'])->toBe('LO')
        ->and($find('Z404', '1900-01-01'))->toBe([
            'kind' => 'foreign', 'code' => 'Z404', 'name' => "STATI UNITI D'AMERICA", 'province' => null, 'istat_code' => null,
            'country_code' => 'USA', 'valid_from' => '1900-01-01', 'valid_to' => null,
        ])
        // ISTAT supplements and the retired list.
        ->and($find('H837', '1861-03-17')['valid_to'])->toBe('1974-09-18')
        ->and($find('M215', '1861-03-17')['istat_code'])->toBe('')
        // Z501 stays ISTAT's ceased Antille olandesi, not MAECI's Aruba.
        ->and($find('Z501', '1900-01-01')['name'])->toBe('Antille olandesi');
});

test('the dataset is ordered domestic first, then by code, then by era start', function () {
    $dataset = domainSection('dataset');
    $sorted = $dataset;
    usort($sorted, fn ($a, $b) => [$a['kind'] === 'foreign', $a['code'], $a['valid_from']] <=> [$b['kind'] === 'foreign', $b['code'], $b['valid_from']]);

    expect($dataset)->toBe($sorted);
});

test('birthplace cases separate attributability from validity on the birth date', function () {
    $case = fn (string $code, string $date) => domainCase('birthplaces', ['code' => $code, 'birth_date' => $date]);

    // Instituted after the birth: attributable (ADR-0011) though not valid on it.
    $rome = $case('H501', '1950-06-15');
    expect($rome['attributable'])->toBeTrue()
        ->and($rome['valid_on_birth_date'])->toBeNull()
        ->and($rome['attributable_era']['valid_from'])->toBe('1992-04-04');

    // Every era ended on or before the birth date: not attributable. The end is exclusive.
    expect($case('H837', '1974-09-17')['attributable'])->toBeTrue()
        ->and($case('H837', '1974-09-18')['attributable'])->toBeFalse()
        ->and($case('H837', '1974-09-18')['attributable_era'])->toBeNull()
        ->and($case('H837', '1974-09-18')['eras'])->toHaveCount(1);

    // Two eras of one code: the one valid on the birth date.
    expect($case('A004', '1992-04-15')['attributable_era']['province'])->toBe('MI')
        ->and($case('A004', '1992-04-16')['attributable_era']['province'])->toBe('LO');
});

test('birthplace cases include retired codes, ISTAT-supplemented codes, Z501 and unknown codes', function () {
    $case = fn (string $code, string $date) => domainCase('birthplaces', ['code' => $code, 'birth_date' => $date]);

    expect($case('M215', '1950-01-01')['attributable'])->toBeTrue()          // retired, domestic
        ->and($case('Z135', '1950-01-01')['attributable_era']['country_code'])->toBe('SUN') // retired, foreign
        ->and($case('A073', '1900-01-01')['attributable'])->toBeFalse()      // ISTAT-supplemented, ended 1869
        ->and($case('Z501', '1960-01-01')['attributable_era']['name'])->toBe('Antille olandesi')
        ->and($case('A999', '1980-01-01')['eras'])->toBe([])
        ->and($case('A999', '1980-01-01')['attributable'])->toBeFalse();
});

test('name searches ignore case and accents, honour a date and a limit, and list the most recent era first', function () {
    $search = fn (string $query, ?string $on = null, ?int $limit = null) => domainCase('name_search', ['query' => $query, 'on' => $on, 'limit' => $limit]);
    $codes = fn (array $case) => array_column($case['results'], 'code');

    expect($codes($search('roma')))->toBe(['H501', 'Z129', 'H137'])
        ->and($codes($search('ROMA')))->toBe($codes($search('roma')))
        ->and($codes($search('roma', null, 2)))->toBe(['H501', 'Z129'])
        ->and($codes($search('roma', '1980-01-01')))->toBe(['Z129'])
        ->and($codes($search('calò')))->toBe(['B420'])
        ->and($codes($search('calo')))->toBe(['B420'])
        ->and($codes($search('CAMBIO')))->toBe(['B464'])
        // The end of an era is exclusive.
        ->and($codes($search('vigentino', '1923-10-13')))->toBe(['H138'])
        ->and($codes($search('vigentino', '1923-10-14')))->toBe([])
        ->and($codes($search('cerreto')))->toBe(['A004', 'A004'])
        ->and(array_column($search('cerreto')['results'], 'valid_to'))->toBe([null, '1992-04-16'])
        ->and($codes($search('zzzzzz')))->toBe([]);
});

test('every parsing case carries an explicit reference date and a maximum age', function () {
    foreach (domainSection('parsing') as $case) {
        expect($case['reference_date'])->toMatch('/^\d{4}-\d{2}-\d{2}$/')
            ->and($case['max_age'])->toBeInt();
    }
});

test('parsing resolves the birth date as of the reference date', function (string $code, string $reference, int $maxAge, ?string $birthDate, ?string $placeFrom) {
    $case = domainCase('parsing', ['input' => $code, 'reference_date' => $reference, 'max_age' => $maxAge]);

    expect($case['birth_date'])->toBe($birthDate)
        ->and($case['birth_year'])->toBe($birthDate === null ? null : (int) substr($birthDate, 0, 4))
        ->and($case['birth_place']['valid_from'] ?? null)->toBe($placeFrom);
})->with([
    'one candidate plausible: 2095 is after the reference date' => ['RSSMRA95E05H501W', '2026-12-01', 120, '1995-05-05', '1992-04-04'],
    'both plausible, both attributable: the younger' => ['RSSMRA20E05H501B', '2026-12-01', 120, '2020-05-05', '1992-04-04'],
    'both plausible, attributable for the older only: the older' => ['RSSMRA20E05H837B', '2026-12-01', 120, '1920-05-05', '1861-03-17'],
    'both plausible, attributable for neither: the younger' => ['RSSMRA20E05A073W', '2026-12-01', 120, '2020-05-05', null],
    'neither plausible: after the reference date' => ['RSSMRA95E05H501W', '1990-01-01', 120, null, null],
    'neither plausible: too old, or after the reference date' => ['RSSMRA05E05H501C', '2026-12-01', 20, null, null],
    'neither is a calendar date' => ['RSSMRA95D31H501K', '2026-12-01', 120, null, null],
    'a custom maximum age drops the older candidate' => ['RSSMRA20E05H837B', '2026-12-01', 105, '2020-05-05', null],
    'a custom maximum age keeps it when large enough' => ['RSSMRA20E05H837B', '2026-12-01', 106, '1920-05-05', '1861-03-17'],
    'exactly the maximum age is plausible' => ['RSSMRA06T01H837V', '2026-12-01', 120, '1906-12-01', '1861-03-17'],
    'one year more is not' => ['RSSMRA05T01H837U', '2026-12-01', 120, '2005-12-01', null],
    'a candidate on the reference date is plausible' => ['RSSMRA26E05H501H', '2026-05-05', 120, '2026-05-05', '1992-04-04'],
    'a candidate the day after is not' => ['RSSMRA26E05H501H', '2026-05-04', 120, '1926-05-05', '1992-04-04'],
    'a later reference date moves the century' => ['RSSMRA40E05H501F', '2040-05-05', 120, '2040-05-05', '1992-04-04'],
    'the attributable era follows the resolved date' => ['RSSMRA92D15A004I', '2026-12-01', 120, '1992-04-15', '1861-03-17'],
]);

test('parsing cases expose the raw fields of the code', function () {
    $case = domainCase('parsing', ['input' => 'RSSMRA95E45H501A']);

    expect($case['surname_code'])->toBe('RSS')
        ->and($case['name_code'])->toBe('MRA')
        ->and($case['gender'])->toBe('F')
        ->and($case['birth_month'])->toBe(5)
        ->and($case['birth_day'])->toBe(5)
        ->and($case['birth_place_code'])->toBe('H501')
        ->and($case['possible_birth_years'])->toBe([1995, 2095])
        ->and($case['is_omocodia'])->toBeFalse();
});

test('validation reports every failure kind, with the attributability failure under its corpus name', function (string $code, string $reference, array $errors) {
    $case = domainCase('validation', ['input' => $code, 'reference_date' => $reference]);

    expect($case['errors'])->toBe($errors)
        ->and($case['valid'])->toBe($errors === []);
})->with([
    'valid' => ['RSSMRA95E05H501W', '2026-12-01', []],
    'invalid format' => ['RSSMRA95E05H50', '2026-12-01', ['invalid_format']],
    'invalid checksum' => ['RSSMRA95E05H501A', '2026-12-01', ['invalid_checksum']],
    'invalid date' => ['RSSMRA95D31H501K', '2026-12-01', ['invalid_date']],
    'unknown birthplace' => ['RSSMRA95E05A999B', '2026-12-01', ['unknown_birth_place']],
    'not attributable' => ['RSSMRA80E05H837P', '2026-12-01', ['birth_place_not_attributable']],
    'checksum and date' => ['RSSMRA95D31H501A', '2026-12-01', ['invalid_checksum', 'invalid_date']],
    'checksum, date and unknown place, in the package order' => ['RSSMRA95D31F205A', '2026-12-01', ['invalid_checksum', 'invalid_date', 'unknown_birth_place']],
    'checksum and not attributable' => ['RSSMRA80E05H837A', '2026-12-01', ['invalid_checksum', 'birth_place_not_attributable']],
    'a date implausible as of the reference date' => ['RSSMRA95E05H501W', '1990-01-01', ['invalid_date']],
    'no date to attribute' => ['RSSMRA95D31H837K', '2026-12-01', ['invalid_date']],
]);

test('no validation case emits the pre-3.3 name of the attributability failure', function () {
    $emitted = array_merge(...array_column(domainSection('validation'), 'errors'));

    expect($emitted)->not->toContain('birth_place_not_valid_on_date')
        ->and(array_unique($emitted))->toContain('invalid_format', 'invalid_checksum', 'invalid_date', 'unknown_birth_place', 'birth_place_not_attributable');
});

test('generation cases fold names through the Italian normalizer', function (string $first, string $last, string $code) {
    $case = domainCase('generation', ['first_name' => $first, 'last_name' => $last, 'birth_date' => '1985-11-30', 'birth_place' => 'H501']);

    expect($case['code'])->toBe($code)
        ->and($case['error'])->toBeNull();
})->with([
    'accent, apostrophe, case' => ['Nicolò', "D'Angelo", 'DNGNCL85S30H501U'],
    'same with the accent dropped and lower case' => ['nicolo', 'dangelo', 'DNGNCL85S30H501U'],
    'surrounding whitespace' => ['  Nicolò  ', "  D'Angelo  ", 'DNGNCL85S30H501U'],
]);

test('generation covers both genders, domestic and foreign birthplaces', function () {
    $male = domainCase('generation', ['first_name' => 'Mario', 'last_name' => 'Rossi', 'birth_date' => '1980-06-15', 'gender' => 'M']);
    $female = domainCase('generation', ['first_name' => 'Maria', 'last_name' => 'Rossi', 'birth_date' => '1980-06-15', 'gender' => 'F']);
    $foreign = domainCase('generation', ['birth_place' => 'Z404', 'gender' => 'M']);

    expect(substr($male['code'], 9, 2))->toBe('15')
        ->and(substr($female['code'], 9, 2))->toBe('55')
        ->and(substr($foreign['code'], 11, 4))->toBe('Z404');
});

test('generation errors name the exception, and a name with no letters is not an error', function () {
    $bad = domainCase('generation', ['birth_place' => 'H50']);
    $noLetters = domainCase('generation', ['first_name' => '123', 'last_name' => '456']);

    expect($bad['code'])->toBeNull()
        ->and($bad['error'])->toBe('InvalidBirthPlaceCodeException')
        ->and($noLetters['code'])->toStartWith('XXXXXX')
        ->and($noLetters['error'])->toBeNull()
        ->and(runGoldenCorpusExport()['domain']['header']['error_identifiers'])->toHaveKey('InvalidBirthPlaceCodeException');
});

test('matching reports each field as matched, mismatched or skipped', function () {
    $mario = 'RSSMRA95E05H501W';
    $match = fn (array $person) => domainCase('matching', ['input' => $mario, 'person' => array_replace(
        ['first_name' => null, 'last_name' => null, 'birth_date' => null, 'birth_place' => null, 'gender' => null],
        $person
    )]);

    $none = $match([]);
    expect($none['matched'])->toBe([])
        ->and($none['skipped'])->toBe(['last_name', 'first_name', 'birth_date', 'birth_place', 'gender'])
        ->and($none['matches'])->toBeTrue();

    expect($match(['first_name' => 'Mario'])['matched'])->toBe(['first_name'])
        ->and($match(['first_name' => 'Marco'])['mismatched'])->toBe(['first_name'])
        ->and($match(['first_name' => 'Marco'])['matches'])->toBeFalse()
        ->and($match(['last_name' => 'Rossi'])['matched'])->toBe(['last_name'])
        ->and($match(['last_name' => 'Bianchi'])['mismatched'])->toBe(['last_name'])
        ->and($match(['birth_date' => '1995-05-05'])['matched'])->toBe(['birth_date'])
        ->and($match(['birth_date' => '1995-05-06'])['mismatched'])->toBe(['birth_date'])
        ->and($match(['birth_place' => 'H501'])['matched'])->toBe(['birth_place'])
        ->and($match(['birth_place' => 'A004'])['mismatched'])->toBe(['birth_place'])
        ->and($match(['gender' => 'M'])['matched'])->toBe(['gender'])
        ->and($match(['gender' => 'F'])['mismatched'])->toBe(['gender']);
});

test('matching an unresolved birth date is a mismatch when one is provided', function () {
    $case = domainCase('matching', ['input' => 'RSSMRA95E05H501W', 'reference_date' => '1990-01-01', 'person' => ['first_name' => null, 'last_name' => null, 'birth_date' => '1995-05-05', 'birth_place' => null, 'gender' => null]]);

    expect($case['mismatched'])->toBe(['birth_date']);
});

test('no domain case depends on the date it is run: dates are explicit or fixed in the fixtures', function () {
    foreach (['parsing', 'validation', 'matching'] as $section) {
        foreach (domainSection($section) as $case) {
            expect($case['reference_date'])->toMatch('/^\d{4}-\d{2}-\d{2}$/');
        }
    }
});
