<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\Contracts\BirthPlace;
use Robertogallea\CodiceFiscale\Data\DomesticBirthPlace;
use Robertogallea\CodiceFiscale\Data\ForeignBirthPlace;
use Robertogallea\CodiceFiscale\Generation\Checksum;

/** Plain-data encodings shared by the domain sections. */
final class Records
{
    /**
     * One era-record. Fields that do not apply to the kind are null
     * (province, istat_code for foreign; country_code for domestic).
     * istat_code is "" for a retired domestic code, which has none.
     * valid_to is null for an open-ended era.
     *
     * @return array<string, mixed>
     */
    public static function birthPlace(BirthPlace $place): array
    {
        return [
            'kind' => $place instanceof ForeignBirthPlace ? 'foreign' : 'domestic',
            'code' => $place->code()->value(),
            'name' => $place->name(),
            'province' => $place instanceof DomesticBirthPlace ? $place->province() : null,
            'istat_code' => $place instanceof DomesticBirthPlace ? $place->istatCode() : null,
            'country_code' => $place instanceof ForeignBirthPlace ? $place->country()->value() : null,
            'valid_from' => self::date($place->validFrom()),
            'valid_to' => $place->validTo() === null ? null : self::date($place->validTo()),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function nullableBirthPlace(?BirthPlace $place): ?array
    {
        return $place === null ? null : self::birthPlace($place);
    }

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d');
    }

    public static function parseDate(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    /** A 15-character prefix completed with its correct check character. */
    public static function withChecksum(string $first15): string
    {
        return $first15.(new Checksum())->calculate($first15);
    }

    /** A 15-character prefix completed with a check character that is not the right one. */
    public static function withWrongChecksum(string $first15): string
    {
        $right = (new Checksum())->calculate($first15);

        return $first15.($right === 'A' ? 'B' : 'A');
    }
}
