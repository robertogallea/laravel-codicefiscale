<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\CodiceFiscale;
use Robertogallea\CodiceFiscale\Exceptions\InvalidCodiceFiscaleException;

/**
 * input -> CodiceFiscale::tryFrom() / from(): the normalized value
 * when accepted, null (and an error identifier from from()) when not.
 */
final class FormatSection implements Section
{
    public function name(): string
    {
        return 'format';
    }

    public function cases(): array
    {
        return array_map(static function (string $input): array {
            $error = null;
            try {
                CodiceFiscale::from($input);
            } catch (InvalidCodiceFiscaleException $e) {
                $error = (new \ReflectionClass($e))->getShortName();
            }

            return [
                'input' => $input,
                'try_from' => CodiceFiscale::tryFrom($input)?->value(),
                'error' => $error,
            ];
        }, StructuralInputs::formatInputs());
    }
}
