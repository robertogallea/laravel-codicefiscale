<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\CodiceFiscale;
use Robertogallea\CodiceFiscale\Data\BirthPlaceCode;
use Robertogallea\CodiceFiscale\Data\PartialPerson;
use Robertogallea\CodiceFiscale\Enums\Gender;
use Robertogallea\CodiceFiscale\Enums\PersonField;
use Robertogallea\CodiceFiscale\Matching\Matcher;
use Robertogallea\CodiceFiscale\Parsing\BirthDate\DefaultBirthDateResolver;
use Robertogallea\CodiceFiscale\Parsing\Parser;

/**
 * (code, reference_date, partial person) -> Matcher::match(): which
 * fields matched, mismatched or were skipped (absent from the
 * person), in the package's field order. A field absent from the
 * person is null in the case.
 */
final class MatchingSection implements Section
{
    private const REFERENCE = '2026-12-01';

    /** Mario Rossi, male, born 1995-05-05 in Roma. */
    private const MARIO = 'RSSMRA95E05H501';

    /** Maria Rossi, female, born 1920-05-05 in San Felice (H837), ended 1974. */
    private const SAN_FELICE = 'RSSMRA20E45H837';

    /**
     * Each case: [code prefix, reference date, person fields]. The
     * fields are first_name, last_name, birth_date, birth_place, gender.
     *
     * @var list<array{string, string, array<string, string>}>
     */
    private const CASES = [
        // Nothing provided: every field is skipped.
        [self::MARIO, self::REFERENCE, []],
        // Each field alone: matching.
        [self::MARIO, self::REFERENCE, ['first_name' => 'Mario']],
        [self::MARIO, self::REFERENCE, ['last_name' => 'Rossi']],
        [self::MARIO, self::REFERENCE, ['birth_date' => '1995-05-05']],
        [self::MARIO, self::REFERENCE, ['birth_place' => 'H501']],
        [self::MARIO, self::REFERENCE, ['gender' => 'M']],
        // Each field alone: mismatching.
        [self::MARIO, self::REFERENCE, ['first_name' => 'Marco']],
        [self::MARIO, self::REFERENCE, ['last_name' => 'Bianchi']],
        [self::MARIO, self::REFERENCE, ['birth_date' => '1995-05-06']],
        [self::MARIO, self::REFERENCE, ['birth_date' => '2095-05-05']],
        [self::MARIO, self::REFERENCE, ['birth_place' => 'A004']],
        [self::MARIO, self::REFERENCE, ['gender' => 'F']],
        // Everything: all matching, one mismatching, all mismatching.
        [self::MARIO, self::REFERENCE, ['first_name' => 'Mario', 'last_name' => 'Rossi', 'birth_date' => '1995-05-05', 'birth_place' => 'H501', 'gender' => 'M']],
        [self::MARIO, self::REFERENCE, ['first_name' => 'Mario', 'last_name' => 'Rossi', 'birth_date' => '1995-05-05', 'birth_place' => 'H501', 'gender' => 'F']],
        [self::MARIO, self::REFERENCE, ['first_name' => 'Luca', 'last_name' => 'Verdi', 'birth_date' => '1980-01-01', 'birth_place' => 'A004', 'gender' => 'F']],
        // Mixed with absent fields.
        [self::MARIO, self::REFERENCE, ['first_name' => 'Mario', 'birth_place' => 'A004']],
        [self::MARIO, self::REFERENCE, ['last_name' => 'Rossi', 'gender' => 'M']],
        // Names are compared as the generator would encode them: case, accents, spacing.
        [self::MARIO, self::REFERENCE, ['first_name' => 'mario', 'last_name' => 'ROSSI']],
        [self::MARIO, self::REFERENCE, ['first_name' => '  Màrio  ', 'last_name' => 'Rössi']],
        // Only the encoded consonants count, so different names can match.
        [self::MARIO, self::REFERENCE, ['first_name' => 'Marcello']],
        [self::MARIO, self::REFERENCE, ['last_name' => 'Rosso']],
        // Birthplace code is compared case-insensitively.
        [self::MARIO, self::REFERENCE, ['birth_place' => 'h501']],
        // The birth date is the resolved one: it depends on the reference date.
        [self::SAN_FELICE, self::REFERENCE, ['birth_date' => '1920-05-05']],
        [self::SAN_FELICE, self::REFERENCE, ['birth_date' => '2020-05-05']],
        [self::SAN_FELICE, self::REFERENCE, ['birth_date' => '1920-05-05', 'birth_place' => 'H837', 'gender' => 'F']],
        ['RSSMRA20E05H501', self::REFERENCE, ['birth_date' => '2020-05-05']],
        ['RSSMRA20E05H501', self::REFERENCE, ['birth_date' => '1920-05-05']],
        ['RSSMRA26E05H501', '2026-03-01', ['birth_date' => '1926-05-05']],
        ['RSSMRA26E05H501', self::REFERENCE, ['birth_date' => '2026-05-05']],
        // No resolvable birth date never matches a provided one, and is skipped when none is.
        ['RSSMRA95E05H501', '1990-01-01', ['birth_date' => '1995-05-05']],
        ['RSSMRA95E05H501', '1990-01-01', ['first_name' => 'Mario']],
        ['RSSMRA95D31H501', self::REFERENCE, ['birth_date' => '1995-04-31']],
        // Birthplace and gender are read from the code whatever the birthplace dataset holds.
        ['RSSMRA80E05Z404', self::REFERENCE, ['birth_place' => 'Z404', 'gender' => 'M']],
        ['RSSMRA80E05F205', self::REFERENCE, ['birth_place' => 'F205']],
        ['RSSMRA80E45F205', self::REFERENCE, ['gender' => 'F']],
        ['RSSMRA80E45F205', self::REFERENCE, ['gender' => 'M']],
    ];

    public function __construct(private readonly FixtureDataset $dataset)
    {
    }

    public function name(): string
    {
        return 'matching';
    }

    public function cases(): array
    {
        $cases = [];

        foreach (self::CASES as [$code, $referenceDate, $fields]) {
            $input = Records::withChecksum($code);
            $matcher = new Matcher(new Parser(
                $this->dataset->repository(),
                new DefaultBirthDateResolver(120, Records::parseDate($referenceDate)),
            ));

            $result = $matcher->match(CodiceFiscale::from($input), new PartialPerson(
                firstName: $fields['first_name'] ?? null,
                lastName: $fields['last_name'] ?? null,
                birthDate: isset($fields['birth_date']) ? Records::parseDate($fields['birth_date']) : null,
                birthPlace: isset($fields['birth_place']) ? BirthPlaceCode::from($fields['birth_place']) : null,
                gender: isset($fields['gender']) ? Gender::from($fields['gender']) : null,
            ));

            $cases[] = [
                'input' => $input,
                'reference_date' => $referenceDate,
                'person' => [
                    'first_name' => $fields['first_name'] ?? null,
                    'last_name' => $fields['last_name'] ?? null,
                    'birth_date' => $fields['birth_date'] ?? null,
                    'birth_place' => $fields['birth_place'] ?? null,
                    'gender' => $fields['gender'] ?? null,
                ],
                'matches' => $result->matches(),
                'matched' => array_map(self::field(...), $result->matched()),
                'mismatched' => array_map(self::field(...), $result->mismatched()),
                'skipped' => array_map(self::field(...), $result->skipped()),
            ];
        }

        return $cases;
    }

    private static function field(PersonField $field): string
    {
        return match ($field) {
            PersonField::FirstName => 'first_name',
            PersonField::LastName => 'last_name',
            PersonField::BirthDate => 'birth_date',
            PersonField::BirthPlace => 'birth_place',
            PersonField::Gender => 'gender',
        };
    }
}
