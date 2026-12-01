<?php

/**
 * Exports the golden corpus the Rust port asserts against.
 *
 *   php tools/golden-corpus/export.php <output-path>
 *
 * See tools/golden-corpus/README.md.
 */

use GoldenCorpus\CanonicalSection;
use GoldenCorpus\ChecksumCalculateSection;
use GoldenCorpus\ChecksumVerifySection;
use GoldenCorpus\Corpus;
use GoldenCorpus\EquivalenceSection;
use GoldenCorpus\FormatSection;
use GoldenCorpus\Provenance;
use GoldenCorpus\VariantsSection;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php tools/golden-corpus/export.php <output-path>\n");
    exit(2);
}

$corpus = new Corpus(new Provenance($root), [
    // Structural sections (no birthplace data needed). #128 appends the domain ones.
    new FormatSection(),
    new ChecksumCalculateSection(),
    new ChecksumVerifySection(),
    new CanonicalSection(),
    new EquivalenceSection(),
    new VariantsSection(),
]);

$directory = dirname($argv[1]);
if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
    fwrite(STDERR, "Cannot create {$directory}\n");
    exit(1);
}

file_put_contents($argv[1], $corpus->toJson());
