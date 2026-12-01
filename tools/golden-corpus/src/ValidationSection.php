<?php

namespace GoldenCorpus;

use Robertogallea\CodiceFiscale\Enums\ValidationError;
use Robertogallea\CodiceFiscale\Parsing\BirthDate\DefaultBirthDateResolver;
use Robertogallea\CodiceFiscale\Parsing\Parser;
use Robertogallea\CodiceFiscale\Validation\Validator;

/**
 * (input, reference_date, max_age) -> Validator::validate(): the
 * failures in the order the package reports them (checksum, then
 * date, then birthplace; a malformed string reports format alone),
 * with the attributability failure renamed (see errorName()).
 */
final class ValidationSection implements Section
{
    private const REFERENCE = '2026-12-01';

    /** The package's name for the attributability failure, and the one the corpus uses. */
    public const PACKAGE_NAME_NOT_ATTRIBUTABLE = 'birth_place_not_valid_on_date';

    public const CORPUS_NAME_NOT_ATTRIBUTABLE = 'birth_place_not_attributable';

    /**
     * [input, reference date, max age]. An input of 15 characters is a
     * prefix completed with its right check character; 15 characters and
     * a trailing "!" stand for the prefix completed with a wrong one;
     * anything else is used verbatim.
     *
     * @var list<array{string, string, int}>
     */
    private const CASES = [
        // Valid.
        ['RSSMRA95E05H501', self::REFERENCE, 120],
        ['RSSMRA95E45H501', self::REFERENCE, 120],
        ['RSSMRA50E05H501', self::REFERENCE, 120], // Roma's only era is instituted after the birth
        ['RSSMRA70E05H837', self::REFERENCE, 120],
        ['RSSMRA20E05H837', self::REFERENCE, 120], // 1920 attributable, 2020 not: resolved to 1920
        ['RSSMRA90E05A004', self::REFERENCE, 120],
        ['RSSMRA80E05Z404', self::REFERENCE, 120],
        ['RSSMRA60E05Z501', self::REFERENCE, 120],
        ['RSSMRA50E05Z135', self::REFERENCE, 120],
        ['RSSMRA50E05M215', self::REFERENCE, 120],
        ['RSSMRA50E05B930', self::REFERENCE, 120],
        // Invalid format: nothing else is checked.
        ['', self::REFERENCE, 120],
        ['RSSMRA95E05H50', self::REFERENCE, 120],
        ['RSSMRA95E05H501ZZ', self::REFERENCE, 120],
        ['RSSMRA95E05 H501Z', self::REFERENCE, 120],
        ['R1SMRA95E05H501Z', self::REFERENCE, 120],
        ['RSSMRA95F05H501Z', self::REFERENCE, 120],
        ['!!!', self::REFERENCE, 120],
        // Invalid checksum alone.
        ['RSSMRA95E05H501!', self::REFERENCE, 120],
        ['RSSMRA80E05Z404!', self::REFERENCE, 120],
        // Invalid date alone: not a calendar date, or not plausible on the reference date.
        ['RSSMRA95D31H501', self::REFERENCE, 120],
        ['RSSMRA95B30H501', self::REFERENCE, 120],
        ['RSSMRA95E05H501', '1990-01-01', 120],
        ['RSSMRA05E05H501', self::REFERENCE, 20],
        ['RSSMRA05T01H501', '2026-11-30', 20],
        // Unknown birthplace alone.
        ['RSSMRA95E05F205', self::REFERENCE, 120],
        ['RSSMRA95E05A999', self::REFERENCE, 120],
        ['RSSMRA95E05Z999', self::REFERENCE, 120],
        // Not attributable alone: every era ended before the birth date.
        ['RSSMRA05T01H837', self::REFERENCE, 120], // 1905 is 121 years old, so 2005 is the only plausible date
        ['RSSMRA80E05H837', self::REFERENCE, 120],
        ['RSSMRA60E05H138', self::REFERENCE, 120],
        ['RSSMRA20E05A073', self::REFERENCE, 120],
        ['RSSMRA10E05B420', self::REFERENCE, 120],
        // Several failures, in the package's order.
        ['RSSMRA95E05F205!', self::REFERENCE, 120],           // checksum, unknown place
        ['RSSMRA95D31H501!', self::REFERENCE, 120],           // checksum, date
        ['RSSMRA95D31F205', self::REFERENCE, 120],            // date, unknown place
        ['RSSMRA95D31F205!', self::REFERENCE, 120],           // checksum, date, unknown place
        ['RSSMRA80E05H837!', self::REFERENCE, 120],           // checksum, not attributable
        ['RSSMRA95E05H501!', '1990-01-01', 120],              // checksum, date
        ['RSSMRA95E05F205', '1990-01-01', 120],               // date, unknown place
        ['RSSMRA95E05F205!', '1990-01-01', 120],              // checksum, date, unknown place
        // The date is unresolved, so there is nothing to attribute: not-attributable never accompanies invalid_date.
        ['RSSMRA95D31H837', self::REFERENCE, 120],
    ];

    public function __construct(private readonly FixtureDataset $dataset)
    {
    }

    public function name(): string
    {
        return 'validation';
    }

    /** The corpus name of a package validation error. */
    public static function errorName(ValidationError $error): string
    {
        return $error->value === self::PACKAGE_NAME_NOT_ATTRIBUTABLE ? self::CORPUS_NAME_NOT_ATTRIBUTABLE : $error->value;
    }

    public function cases(): array
    {
        $cases = [];

        foreach (self::CASES as [$input, $referenceDate, $maxAge]) {
            $input = $this->complete($input);
            $validator = new Validator(
                $this->dataset->repository(),
                parser: new Parser(
                    $this->dataset->repository(),
                    new DefaultBirthDateResolver($maxAge, Records::parseDate($referenceDate)),
                ),
            );
            $result = $validator->validate($input);

            $cases[] = [
                'input' => $input,
                'reference_date' => $referenceDate,
                'max_age' => $maxAge,
                'valid' => $result->valid(),
                'errors' => array_map(self::errorName(...), $result->errors()),
            ];
        }

        return $cases;
    }

    /** Completes a 15-character prefix with its check character, or a wrong one for "!"; anything else is verbatim. */
    private function complete(string $input): string
    {
        if (strlen($input) === 15) {
            return Records::withChecksum($input);
        }

        if (strlen($input) === 16 && str_ends_with($input, '!')) {
            return Records::withWrongChecksum(substr($input, 0, 15));
        }

        return $input;
    }
}
