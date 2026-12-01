<?php

namespace Robertogallea\CodiceFiscale\Enums;

enum ValidationError: string
{
    case InvalidFormat = 'invalid_format';
    case InvalidChecksum = 'invalid_checksum';
    case InvalidDate = 'invalid_date';
    case UnknownBirthPlace = 'unknown_birth_place';
    case BirthPlaceNotAttributable = 'birth_place_not_attributable';

    /**
     * PHP enums cannot alias a case, so the pre-3.3 name is a constant
     * pointing at the renamed case: `ValidationError::BirthPlaceNotValidOnDate`
     * is the very same instance as `BirthPlaceNotAttributable`, so `===`,
     * `match` and `in_array(..., true)` against it keep working. It is not
     * listed by `cases()`, and `tryFrom('birth_place_not_valid_on_date')`
     * no longer resolves (the backing value changed). ADR-0016.
     *
     * @deprecated since 3.3, use {@see self::BirthPlaceNotAttributable}; removed in 4.0.
     */
    public const BirthPlaceNotValidOnDate = self::BirthPlaceNotAttributable;
}
