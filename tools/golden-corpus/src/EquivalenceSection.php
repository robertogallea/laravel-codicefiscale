<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\CodiceFiscale;

/** (a, b) -> CodiceFiscale::isEquivalentTo(). */
final class EquivalenceSection implements Section
{
    public function name(): string
    {
        return 'omocodia_equivalence';
    }

    public function cases(): array
    {
        return array_map(static fn (array $pair): array => [
            'a' => $pair[0],
            'b' => $pair[1],
            'equivalent' => CodiceFiscale::from($pair[0])->isEquivalentTo(CodiceFiscale::from($pair[1])),
        ], StructuralInputs::equivalencePairs());
    }
}
