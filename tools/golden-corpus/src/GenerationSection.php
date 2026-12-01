<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\Data\BirthPlaceCode;
use Robertogallea\CodiceFiscale\Data\Person;
use Robertogallea\CodiceFiscale\Enums\Gender;
use Robertogallea\CodiceFiscale\Exceptions\InvalidBirthPlaceCodeException;
use Robertogallea\CodiceFiscale\Generation\Generator;

/**
 * Person fields -> Generator::generate(). Generation needs no
 * repository: the birthplace is just its code. The only way
 * generation fails is a birthplace code that is not 4 characters of
 * a letter and three digits (InvalidBirthPlaceCodeException, raised
 * building the Person's BirthPlaceCode); a name with no letters
 * encodes as "XXX", it does not fail.
 */
final class GenerationSection implements Section
{
    /**
     * [first name, last name, birth date, birthplace code, gender].
     *
     * @var list<array{string, string, string, string, string}>
     */
    private const CASES = [
        // Plain, both genders.
        ['Mario', 'Rossi', '1980-01-01', 'H501', 'M'],
        ['Maria', 'Rossi', '1980-01-01', 'H501', 'F'],
        ['Mario', 'Rossi', '1995-05-05', 'A004', 'M'],
        // Surname codes: 3+ consonants, vowels pad, X pads.
        ['Anna', 'Bianchi', '1970-02-03', 'H501', 'F'],
        ['Luca', 'Verdi', '1970-02-03', 'H501', 'M'],
        ['Luca', 'Rea', '1970-02-03', 'H501', 'M'],
        ['Luca', 'Fo', '1970-02-03', 'H501', 'M'],
        ['Luca', 'Li', '1970-02-03', 'H501', 'M'],
        ['Luca', 'Ng', '1970-02-03', 'H501', 'M'],
        ['Luca', 'A', '1970-02-03', 'H501', 'M'],
        // First-name codes: 4+ consonants skip the second; fewer pad as for surnames.
        ['Francesco', 'Neri', '1970-02-03', 'H501', 'M'],
        ['Giampiero', 'Neri', '1970-02-03', 'H501', 'M'],
        ['Gian', 'Neri', '1970-02-03', 'H501', 'M'],
        ['Gigi', 'Neri', '1970-02-03', 'H501', 'M'],
        ['Ugo', 'Neri', '1970-02-03', 'H501', 'M'],
        ['Io', 'Neri', '1970-02-03', 'H501', 'M'],
        ['Al', 'Neri', '1970-02-03', 'H501', 'M'],
        // Normalizer: accents, apostrophes, case, whitespace, hyphens, digits.
        ['Nicolò', 'D\'Angelo', '1985-11-30', 'H501', 'M'],
        ['NICOLÒ', "D'ANGELO", '1985-11-30', 'H501', 'M'],
        ['nicolo', 'dangelo', '1985-11-30', 'H501', 'M'],
        ['  Nicolò  ', "  D'Angelo  ", '1985-11-30', 'H501', 'M'],
        ['Anna-Maria', 'De Luca', '1985-11-30', 'H501', 'F'],
        ['Anna Maria', "Dell'Acqua", '1985-11-30', 'H501', 'F'],
        ['Zoë', 'Müller', '1985-11-30', 'H501', 'F'],
        ['José', 'Núñez', '1985-11-30', 'H501', 'M'],
        ['François', 'Garçon', '1985-11-30', 'H501', 'M'],
        ['Ångström', 'Åkesson', '1985-11-30', 'H501', 'M'],
        ['Àèìòù', 'Áéíóú', '1985-11-30', 'H501', 'M'],
        ['Mário', 'Ýñez', '1985-11-30', 'H501', 'M'],
        ['Lars', 'Strauß', '1985-11-30', 'H501', 'M'],
        ['Mario2', 'Ros3si', '1985-11-30', 'H501', 'M'],
        // Characters the normalizer drops entirely.
        ['Мария', 'Иванова', '1985-11-30', 'H501', 'F'],
        ['', '', '1985-11-30', 'H501', 'M'],
        ['Mario', '', '1985-11-30', 'H501', 'M'],
        ['', 'Rossi', '1985-11-30', 'H501', 'M'],
        ['123', '456', '1985-11-30', 'H501', 'M'],
        // Dates: two-digit year only, month letters, day offset for women, leap day.
        ['Mario', 'Rossi', '1900-01-01', 'H501', 'M'],
        ['Mario', 'Rossi', '2000-01-01', 'H501', 'M'],
        ['Maria', 'Rossi', '1999-12-31', 'H501', 'F'],
        ['Maria', 'Rossi', '2024-02-29', 'H501', 'F'],
        ['Mario', 'Rossi', '1980-06-15', 'H501', 'M'],
        ['Maria', 'Rossi', '1980-06-15', 'H501', 'F'],
        ['Mario', 'Rossi', '1980-07-31', 'H501', 'M'],
        ['Maria', 'Rossi', '1980-09-09', 'H501', 'F'],
        ['Mario', 'Rossi', '1980-10-10', 'H501', 'M'],
        ['Maria', 'Rossi', '1980-08-20', 'H501', 'F'],
        // Birthplaces: domestic, foreign, retired, unknown to every source, lowercase.
        ['Mario', 'Rossi', '1980-01-01', 'Z404', 'M'],
        ['Maria', 'Rossi', '1980-01-01', 'Z501', 'F'],
        ['Mario', 'Rossi', '1960-01-01', 'Z135', 'M'],
        ['Mario', 'Rossi', '1960-01-01', 'M215', 'M'],
        ['Mario', 'Rossi', '1960-01-01', 'F205', 'M'],
        ['Mario', 'Rossi', '1960-01-01', 'h501', 'M'],
        ['Mario', 'Rossi', '1960-01-01', ' H501 ', 'M'],
        // Errors: a birthplace code that is not a letter and three digits.
        ['Mario', 'Rossi', '1980-01-01', 'H50', 'M'],
        ['Mario', 'Rossi', '1980-01-01', 'H5011', 'M'],
        ['Mario', 'Rossi', '1980-01-01', '', 'M'],
        ['Mario', 'Rossi', '1980-01-01', '1501', 'M'],
        ['Mario', 'Rossi', '1980-01-01', 'HH01', 'M'],
        ['Mario', 'Rossi', '1980-01-01', 'H5 1', 'M'],
    ];

    public function name(): string
    {
        return 'generation';
    }

    public function cases(): array
    {
        $generator = new Generator();
        $cases = [];

        foreach (self::CASES as [$firstName, $lastName, $birthDate, $birthPlace, $gender]) {
            $code = null;
            $error = null;

            try {
                $code = $generator->generate(new Person(
                    firstName: $firstName,
                    lastName: $lastName,
                    birthDate: Records::parseDate($birthDate),
                    birthPlace: BirthPlaceCode::from($birthPlace),
                    gender: Gender::from($gender),
                ))->value();
            } catch (InvalidBirthPlaceCodeException $e) {
                $error = (new \ReflectionClass($e))->getShortName();
            }

            $cases[] = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'birth_date' => $birthDate,
                'birth_place' => $birthPlace,
                'gender' => $gender,
                'code' => $code,
                'error' => $error,
            ];
        }

        return $cases;
    }
}
