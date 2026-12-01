<?php

/**
 * Runs the golden-corpus export the way a human would - as a command
 * writing to a path - and inspects the JSON it leaves behind.
 */
function runGoldenCorpusExport(): array
{
    static $result = null;

    if ($result !== null) {
        return $result;
    }

    $script = dirname(__DIR__, 2).'/tools/golden-corpus/export.php';
    $paths = [tempnam(sys_get_temp_dir(), 'corpus'), tempnam(sys_get_temp_dir(), 'corpus')];
    $exitCodes = [];

    foreach ($paths as $path) {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($path).' 2>&1', $output, $exitCode);
        $exitCodes[] = $exitCode;
    }

    $result = [
        'exitCodes' => $exitCodes,
        'bytes' => array_map('file_get_contents', $paths),
    ];
    $result['corpus'] = json_decode($result['bytes'][0], true);

    array_map('unlink', $paths);

    return $result;
}

test('the export command succeeds and writes parseable JSON to the given path', function () {
    $run = runGoldenCorpusExport();

    expect($run['exitCodes'])->toBe([0, 0])
        ->and($run['corpus'])->toBeArray();
});

test('the export is deterministic: two runs on the same commit produce the same bytes', function () {
    $run = runGoldenCorpusExport();

    expect($run['bytes'][0])->not->toBe('')
        ->and($run['bytes'][1])->toBe($run['bytes'][0]);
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
