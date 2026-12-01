<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\CodiceFiscale;
use Robertogallea\CodiceFiscale\Omocodia\Omocodia;
use Robertogallea\CodiceFiscale\Parsing\BirthDate\DefaultBirthDateResolver;
use Robertogallea\CodiceFiscale\Parsing\Parser;

/**
 * (code, reference_date, max_age) -> every Parser field, with the
 * birth date resolved as of the explicit reference date.
 */
final class ParsingSection implements Section
{
    private const REFERENCE = '2026-12-01';

    /**
     * [15-character prefix, reference date, max age]. Prefixes read
     * surname+name codes, year, month letter, day, birthplace code.
     *
     * @var list<array{string, string, int}>
     */
    private const CASES = [
        // One candidate plausible: 2095 is after the reference date.
        ['RSSMRA95E05H501', self::REFERENCE, 120],
        ['RSSMRA95E45H501', self::REFERENCE, 120],
        // Only one candidate is a calendar date (1900 is not a leap year).
        ['RSSMRA00B29H501', self::REFERENCE, 120],
        // A candidate dated after the reference date is not plausible...
        ['RSSMRA26E05H501', '2026-03-01', 120],
        // ...a candidate dated on it is.
        ['RSSMRA26E05H501', '2026-05-05', 120],
        ['RSSMRA26E05H501', '2026-05-04', 120],
        ['RSSMRA26E05H501', self::REFERENCE, 120],
        // Both plausible, both attributable: the younger wins.
        ['RSSMRA20E05H501', self::REFERENCE, 120],
        ['RSSMRA20E05A004', self::REFERENCE, 120],
        ['RSSMRA20E05Z404', self::REFERENCE, 120],
        ['RSSMRA20E05M215', self::REFERENCE, 120],
        ['RSSMRA10E05Z135', self::REFERENCE, 120],
        // Both plausible, attributable for the older candidate only: the older wins.
        ['RSSMRA20E05H837', self::REFERENCE, 120],
        ['RSSMRA20E45H837', self::REFERENCE, 120],
        ['RSSMRA10E05H138', self::REFERENCE, 120],
        ['RSSMRA70E05H837', self::REFERENCE, 120],
        // Both plausible, attributable for neither: the younger wins.
        ['RSSMRA20E05A073', self::REFERENCE, 120],
        ['RSSMRA20E05A999', self::REFERENCE, 120],
        ['RSSMRA20E05Z999', self::REFERENCE, 120],
        // The tie-break uses the reference date's plausibility first: 2070 is not plausible.
        ['RSSMRA70E05H501', self::REFERENCE, 120],
        // Neither plausible: both candidates are after the reference date.
        ['RSSMRA95E05H501', '1990-01-01', 120],
        ['RSSMRA05E05H501', '1900-01-01', 120],
        // Neither plausible: too old, and the other is after the reference date.
        ['RSSMRA05E05H501', '2020-01-01', 10],
        ['RSSMRA05E05H501', self::REFERENCE, 20],
        // Neither is a calendar date.
        ['RSSMRA95D31H501', self::REFERENCE, 120],
        ['RSSMRA95B30H501', self::REFERENCE, 120],
        ['RSSMRA95B70H501', self::REFERENCE, 120],
        // Custom maximum age: the older candidate drops out.
        ['RSSMRA20E05H501', self::REFERENCE, 100],
        ['RSSMRA20E05H837', self::REFERENCE, 100],
        ['RSSMRA20E05H837', self::REFERENCE, 106],
        ['RSSMRA20E05H837', self::REFERENCE, 105],
        ['RSSMRA20E05H837', self::REFERENCE, 0],
        // The age bound is on whole years elapsed: exactly 120 is plausible, 121 is not.
        ['RSSMRA06T01H837', self::REFERENCE, 120],
        ['RSSMRA06T01H837', '2026-11-30', 120],
        ['RSSMRA05T01H837', self::REFERENCE, 120],
        ['RSSMRA05T01H837', '2026-11-30', 120],
        ['RSSMRA05T01H837', '2026-11-30', 121],
        // Leap-day birth (1904-02-29, the only candidate attributable for H837): whole years
        // elapsed on and around the anniversary in a non-leap year.
        ['RSSMRA04B29H837', '2024-02-28', 119],
        ['RSSMRA04B29H837', '2024-02-28', 120],
        ['RSSMRA04B29H837', '2024-02-29', 119],
        ['RSSMRA04B29H837', '2024-02-29', 120],
        ['RSSMRA04B29H837', '2025-02-28', 119],
        ['RSSMRA04B29H837', '2025-02-28', 120],
        ['RSSMRA04B29H837', '2025-03-01', 119],
        ['RSSMRA04B29H837', '2025-03-01', 120],
        ['RSSMRA04B29H837', '2025-03-01', 121],
        // The same code resolves differently as of different reference dates.
        ['RSSMRA40E05H501', '2030-01-01', 120],
        ['RSSMRA40E05H501', '2039-12-31', 120],
        ['RSSMRA40E05H501', '2040-05-05', 120],
        ['RSSMRA40E05H501', '2160-05-05', 120],
        ['RSSMRA40E05H501', '2160-05-05', 130],
        // Attributable era varies with the resolved date.
        ['RSSMRA90E05A004', self::REFERENCE, 120],
        ['RSSMRA92D16A004', self::REFERENCE, 120],
        ['RSSMRA92D15A004', self::REFERENCE, 120],
        ['RSSMRA80E05A004', self::REFERENCE, 120],
        ['RSSMRA10E05A004', self::REFERENCE, 120],
        // Foreign, retired and unknown birthplaces.
        ['RSSMRA80E05Z404', self::REFERENCE, 120],
        ['RSSMRA60E05Z501', self::REFERENCE, 120],
        ['RSSMRA50E05Z135', self::REFERENCE, 120],
        ['RSSMRA50E05M215', self::REFERENCE, 120],
        ['RSSMRA50E05F205', self::REFERENCE, 120],
        // Female, and every month letter.
        ['RSSMRA80A41H501', self::REFERENCE, 120],
        ['RSSMRA80B42H501', self::REFERENCE, 120],
        ['RSSMRA80C43H501', self::REFERENCE, 120],
        ['RSSMRA80D44H501', self::REFERENCE, 120],
        ['RSSMRA80H45H501', self::REFERENCE, 120],
        ['RSSMRA80L46H501', self::REFERENCE, 120],
        ['RSSMRA80M47H501', self::REFERENCE, 120],
        ['RSSMRA80P48H501', self::REFERENCE, 120],
        ['RSSMRA80R49H501', self::REFERENCE, 120],
        ['RSSMRA80S50H501', self::REFERENCE, 120],
        ['RSSMRA80T71H501', self::REFERENCE, 120],
    ];

    public function __construct(private readonly FixtureDataset $dataset)
    {
    }

    public function name(): string
    {
        return 'parsing';
    }

    public function cases(): array
    {
        $cases = [];

        foreach ($this->inputs() as [$input, $referenceDate, $maxAge]) {
            $parser = new Parser(
                $this->dataset->repository(),
                new DefaultBirthDateResolver($maxAge, Records::parseDate($referenceDate)),
            );
            $parsed = $parser->parse(CodiceFiscale::from($input));
            $birthDate = $parsed->birthDate();

            $cases[] = [
                'input' => $input,
                'reference_date' => $referenceDate,
                'max_age' => $maxAge,
                'surname_code' => $parsed->surnameCode(),
                'name_code' => $parsed->nameCode(),
                'gender' => $parsed->gender()->value,
                'birth_month' => $parsed->birthMonth(),
                'birth_day' => $parsed->birthDay(),
                'birth_place_code' => $parsed->birthPlaceCode()->value(),
                'is_omocodia' => $parsed->isOmocodia(),
                'possible_birth_years' => $parsed->possibleBirthYears(),
                'birth_date' => $birthDate === null ? null : Records::date($birthDate),
                'birth_year' => $parsed->birthYear(),
                'birth_place' => Records::nullableBirthPlace($parsed->birthPlace()),
            ];
        }

        return $cases;
    }

    /** @return list<array{string, string, int}> */
    private function inputs(): array
    {
        $inputs = [];

        foreach (self::CASES as [$prefix, $referenceDate, $maxAge]) {
            $inputs[] = [Records::withChecksum($prefix), $referenceDate, $maxAge];
        }

        // Omocodia: letter-substituted variants parse like the canonical code.
        foreach (['RSSMRA20E05H837', 'RSSMRA95E45H501'] as $canonical) {
            $variants = [...(new Omocodia())->variants(CodiceFiscale::from(Records::withChecksum(substr($canonical, 0, 15))))];

            foreach ([1, 64, 127] as $index) {
                $inputs[] = [$variants[$index]->value(), self::REFERENCE, 120];
            }
        }

        return $inputs;
    }
}
