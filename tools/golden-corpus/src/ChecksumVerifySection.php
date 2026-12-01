<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\Generation\Checksum;

/** Full 16-character code -> Checksum::verify(), with every possible final letter tried on a few codes. */
final class ChecksumVerifySection implements Section
{
    public function name(): string
    {
        return 'checksum_verify';
    }

    public function cases(): array
    {
        $checksum = new Checksum();
        $cases = [];

        foreach (['RSSMRA95E05F205', 'RBRRHR93L09Z357', 'MKJRLA80A01L4L7'] as $prefix) {
            foreach (range('A', 'Z') as $letter) {
                $code = $prefix.$letter;
                $cases[$code] = ['code' => $code, 'valid' => $checksum->verify($code)];
            }
        }

        return array_values($cases);
    }
}
