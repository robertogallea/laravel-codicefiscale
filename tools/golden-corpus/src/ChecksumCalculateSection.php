<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\Generation\Checksum;

/** First 15 characters -> the check character Checksum::calculate() returns. */
final class ChecksumCalculateSection implements Section
{
    public function name(): string
    {
        return 'checksum_calculate';
    }

    public function cases(): array
    {
        $checksum = new Checksum();

        return array_map(static fn (string $prefix): array => [
            'input' => $prefix,
            'check_character' => $checksum->calculate($prefix),
        ], StructuralInputs::checksumPrefixes());
    }
}
