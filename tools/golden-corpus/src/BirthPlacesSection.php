<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\Data\BirthPlaceCode;
use Robertogallea\CodiceFiscale\Support\BirthPlaceAttributability;

/**
 * (code, birth_date) -> eras(), the attributable era (null when the
 * code is not attributable) and find() on the birth date (the era
 * valid exactly on it, which attributability deliberately does not
 * require).
 */
final class BirthPlacesSection implements Section
{
    /**
     * code => birth dates. Retired and ISTAT-supplemented codes, Z501,
     * a two-era ANPR code, an ANPR code with a single later era, and
     * a code no source carries.
     */
    private const SELECTION = [
        // ANPR: two eras sharing one code (province change 1992-04-16).
        'A004' => ['1861-03-17', '1900-01-01', '1992-04-15', '1992-04-16', '2000-01-01'],
        // ANPR: a single era instituted 1992-04-04, so earlier births take the later era.
        'H501' => ['1950-06-15', '1992-04-03', '1992-04-04', '2020-01-01'],
        // ISTAT suppressed comuni: one era ending on the suppression date (exclusive).
        'H837' => ['1861-03-16', '1861-03-17', '1974-09-17', '1974-09-18', '1980-01-01'],
        'H138' => ['1900-01-01', '1923-10-13', '1923-10-14', '1950-01-01'],
        'A073' => ['1860-01-01', '1868-12-31', '1869-04-01', '1900-01-01'],
        'B420' => ['1869-03-31', '1869-04-01'],
        // Retired domestic codes: maximally wide era, always attributable.
        'M215' => ['1850-01-01', '1861-03-17', '1950-01-01', '2020-01-01'],
        'M306' => ['1930-01-01'],
        'B930' => ['1920-01-01'],
        // Foreign: MAECI, ISTAT-supplemented, ISTAT-reassigned (Z501), retired.
        'Z404' => ['1900-01-01', '1980-01-01', '2020-01-01'],
        'Z221' => ['1960-01-01'],
        'Z501' => ['1900-01-01', '1960-01-01', '2000-01-01'],
        'Z135' => ['1950-01-01', '1990-01-01'],
        'Z136' => ['1950-01-01'],
        'Z239' => ['1960-01-01'],
        // Never existed in any source.
        'A999' => ['1980-01-01'],
        'Z999' => ['1980-01-01'],
    ];

    public function __construct(private readonly FixtureDataset $dataset)
    {
    }

    public function name(): string
    {
        return 'birthplaces';
    }

    public function cases(): array
    {
        $repository = $this->dataset->repository();
        $cases = [];

        foreach (self::SELECTION as $value => $dates) {
            $code = BirthPlaceCode::from($value);
            $eras = $repository->eras($code);

            foreach ($dates as $date) {
                $birthDate = Records::parseDate($date);
                $era = BirthPlaceAttributability::era($eras, $birthDate);

                $cases[] = [
                    'code' => $value,
                    'birth_date' => $date,
                    'eras' => array_map(Records::birthPlace(...), $eras),
                    'attributable' => $era !== null,
                    'attributable_era' => Records::nullableBirthPlace($era),
                    'valid_on_birth_date' => Records::nullableBirthPlace($repository->find($code, $birthDate)),
                ];
            }
        }

        return $cases;
    }
}
