<?php

/**
 * Exports the golden corpora the Rust port asserts against.
 *
 *   php tools/golden-corpus/export.php <output-directory>
 *
 * Writes structural.json and domain.json into the directory.
 * See tools/golden-corpus/README.md.
 */

use GoldenCorpus\BirthPlacesSection;
use GoldenCorpus\CanonicalSection;
use GoldenCorpus\ChecksumCalculateSection;
use GoldenCorpus\ChecksumVerifySection;
use GoldenCorpus\Corpus;
use GoldenCorpus\DatasetSection;
use GoldenCorpus\EquivalenceSection;
use GoldenCorpus\FixtureDataset;
use GoldenCorpus\FormatSection;
use GoldenCorpus\GenerationSection;
use GoldenCorpus\MatchingSection;
use GoldenCorpus\NameSearchSection;
use GoldenCorpus\ParsingSection;
use GoldenCorpus\Provenance;
use GoldenCorpus\ValidationSection;
use GoldenCorpus\VariantsSection;
use Robertogallea\CodiceFiscale\Enums\ValidationError;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php tools/golden-corpus/export.php <output-directory>\n");
    exit(2);
}

$directory = $argv[1];
if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
    fwrite(STDERR, "Cannot create {$directory}\n");
    exit(1);
}

$provenance = new Provenance($root);

$structural = new Corpus($provenance, 'structural', [
    new FormatSection(),
    new ChecksumCalculateSection(),
    new ChecksumVerifySection(),
    new CanonicalSection(),
    new EquivalenceSection(),
    new VariantsSection(),
], [
    'InvalidCodiceFiscaleException' => 'CodiceFiscale::from() on a string that is not structurally valid.',
]);

$dataset = FixtureDataset::build($root);

$domain = new Corpus($provenance, 'domain', [
    new DatasetSection($dataset),
    new BirthPlacesSection($dataset),
    new NameSearchSection($dataset),
    new ParsingSection($dataset),
    new ValidationSection($dataset),
    new GenerationSection(),
    new MatchingSection($dataset),
], [
    'InvalidBirthPlaceCodeException' => 'Building a Person for generation with a birthplace code that is not a letter and three digits.',
], [
    'fixtures' => $dataset->fixtures(),
    'fixed_lists' => $dataset->fixedLists(),
    'import' => [
        'command' => 'codice-fiscale:update-places, run on the fixtures above served in place of the upstream sources (in-memory SQLite, no network)',
        'order' => [
            'municipalities: ANPR comuni, then ISTAT suppressed comuni for codes ANPR lacks, then the retired domestic list for codes neither carries',
            'countries: the retired foreign list, then ISTAT current countries, then MAECI, then ISTAT historical countries (which win Z501 over MAECI)',
        ],
    ],
    'conventions' => [
        'dates' => 'YYYY-MM-DD strings',
        'valid_to' => 'exclusive end of an era; null when open-ended (no sentinel is used)',
        'dataset_order' => 'domestic records before foreign, then by code (byte order), then by valid_from',
        'reference_date' => 'every parsing, validation and matching case carries the reference date as of which the birth year is resolved; none depends on today',
        'max_age' => 'the maximum age, in whole years elapsed, as of the reference date, for a birth date to be plausible',
        'name_search_order' => 'as the package returns it: open-ended eras first, then later valid_to, then later valid_from; cases whose order that key does not determine are not exported',
    ],
    'validation_error_mapping' => [
        ...array_combine(
            array_map(static fn (ValidationError $e): string => $e->value, ValidationError::cases()),
            array_map(ValidationSection::errorName(...), ValidationError::cases()),
        ),
    ],
    'validation_error_order' => 'invalid_format alone for a malformed string; otherwise invalid_checksum, invalid_date, then unknown_birth_place or birth_place_not_attributable',
]);

file_put_contents($directory.'/structural.json', $structural->toJson());
file_put_contents($directory.'/domain.json', $domain->toJson());
