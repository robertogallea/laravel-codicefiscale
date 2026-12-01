<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\CodiceFiscale;
use Robertogallea\CodiceFiscale\Omocodia\Omocodia;

/**
 * code -> Omocodia::variants(). The package yields the 128 variants
 * in a fixed order; "index" is the position in that order (see the
 * README for how index bits map to substituted positions). Codes
 * listed in FULL carry all 128; the others carry a spread (SAMPLE_INDICES:
 * canonical, each single position, each complement, and mixed subsets).
 */
final class VariantsSection implements Section
{
    private const FULL = [
        'RSSMRA95E05F205Z',
        'RSSMRA95E45F205D',
        'RBRRHR93L09Z357P',
        'MKJRLA80A01L4L7I', // input is itself a variant: output equals its canonical's
    ];

    private const SAMPLED = [
        'RSSMAX95E05F205P',
        'RSSMRA95E05F20RU',
        'RSSMRA95e05F205z',
        'BNCGNN45T10A944X',
        'VRDLCU00A01H501A',
        'RSSMRA64C14Z100Q',
    ];

    private const SAMPLE_INDICES = [
        0, 1, 2, 4, 8, 16, 32, 64,        // one position
        127, 126, 125, 123, 119, 111, 95, 63, // all but one
        3, 12, 21, 42, 48, 85, 100, 105,  // mixed
    ];

    public function name(): string
    {
        return 'omocodia_variants';
    }

    public function cases(): array
    {
        $omocodia = new Omocodia();
        $cases = [];

        foreach ([...self::FULL, ...self::SAMPLED] as $input) {
            $full = in_array($input, self::FULL, true);
            $variants = [];

            foreach ($omocodia->variants(CodiceFiscale::from($input)) as $index => $variant) {
                if ($full || in_array($index, self::SAMPLE_INDICES, true)) {
                    $variants[] = [
                        'index' => $index,
                        'code' => $variant->value(),
                        'level' => $omocodia->level($variant),
                    ];
                }
            }

            $cases[] = ['input' => $input, 'scope' => $full ? 'full' : 'sample', 'variants' => $variants];
        }

        return $cases;
    }
}
