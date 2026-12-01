<?php

namespace Robertogallea\CodiceFiscale\Laravel\Translation;

use Illuminate\Support\Facades\Lang;

/**
 * Resolves a `codicefiscale::validation.*` message.
 *
 * Until 4.0 an app's override of the pre-3.3 key of the attributability
 * failure (`birth_place_not_valid_on_date`) still applies: the package no
 * longer ships that key, so its presence in the namespace can only come
 * from an app's own lang/vendor/codicefiscale/{locale}/validation.php,
 * which Laravel merges over the package's files. ADR-0016.
 */
final class ValidationMessages
{
    /** @deprecated Removed in 4.0, together with ValidationError::BirthPlaceNotValidOnDate. */
    private const DEPRECATED_KEYS = [
        'birth_place_not_attributable' => 'birth_place_not_valid_on_date',
    ];

    /** @param array<string, string> $replace */
    public static function get(string $key, array $replace): string
    {
        $key = self::overriddenDeprecatedKey($key) ?? $key;

        $message = trans("codicefiscale::validation.$key", $replace);

        return is_string($message) ? $message : $key;
    }

    private static function overriddenDeprecatedKey(string $key): ?string
    {
        $deprecated = self::DEPRECATED_KEYS[$key] ?? null;

        if ($deprecated !== null && Lang::has("codicefiscale::validation.$deprecated")) {
            return $deprecated;
        }

        return null;
    }
}
