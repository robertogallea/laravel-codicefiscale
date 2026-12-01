<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\CodiceFiscale;
use Robertogallea\CodiceFiscale\Omocodia\Omocodia;

/** code -> Omocodia::canonical() value and Omocodia::level(). */
final class CanonicalSection implements Section
{
    public function name(): string
    {
        return 'omocodia_canonical';
    }

    public function cases(): array
    {
        $omocodia = new Omocodia();

        return array_map(static function (string $input) use ($omocodia): array {
            $cf = CodiceFiscale::from($input);

            return [
                'input' => $input,
                'canonical' => $omocodia->canonical($cf)->value(),
                'level' => $omocodia->level($cf),
            ];
        }, StructuralInputs::canonicalInputs());
    }
}
