<?php

namespace GoldenCorpus;

/**
 * Hand-picked and systematically enumerated INPUT strings for the
 * structural sections. Outputs never come from here - every section
 * obtains them by calling the package.
 */
final class StructuralInputs
{
    /** A spread of realistic codes: male, female (day + 40), foreign birthplace, short names. */
    public const REALISTIC = [
        'RSSMRA95E05F205Z',   // male, domestic
        'RSSMRA95E45F205D',   // female (day + 40)
        'RBRRHR93L09Z357P',   // foreign birthplace
        'RSSMAX95E05F205P',   // short name padded with X
        'MKJRLA80A01L4L7I',   // multiple omocodia substitutions
        'RSSMRA95E05F20RU',   // one omocodia substitution (birthplace digit)
    ];

    private const POSITION_COUNT = 16;

    /** @return list<string> */
    public static function formatInputs(): array
    {
        $valid = 'RSSMRA95E05F205Z';

        $inputs = [
            ...self::REALISTIC,
            // case and whitespace handling
            'rssmra95e05f205z',
            'RssMra95e05F205z',
            ' RSSMRA95E05F205Z',
            'RSSMRA95E05F205Z ',
            "\tRSSMRA95E05F205Z\n",
            "\r\nRSSMRA95E05F205Z\r\n",
            "\u{0B}RSSMRA95E05F205Z\u{0C}",
            "\0RSSMRA95E05F205Z",
            "\u{A0}RSSMRA95E05F205Z",
            "RSSMRA95E05F205Z\u{A0}",
            'RSSMRA95E05 F205Z',
            'RSS MRA 95E05 F205 Z',
            "RSSMRA95E05F205Z\nRSSMRA95E05F205Z",
            // size
            '',
            ' ',
            'R',
            'RSSMRA95E05F205',
            'RSSMRA95E05F205ZZ',
            str_repeat('A', 64),
            // wrong check character is structure-valid
            'RSSMRA95E05F205A',
            // non-ASCII letters and digits that look right
            "RSSMRA95E05F205\u{DF}",
            "RSSMR\u{C0}95E05F205Z",
            "RSSMRA\u{FF19}\u{FF15}E05F205Z",
            "r\u{131}ssmra95e05f205z",
            "RSSMRA95E05F205\u{17F}",
            "rssmra95e05f205\u{FB01}",
        ];

        // every character class, at every position
        foreach (range(0, self::POSITION_COUNT - 1) as $position) {
            foreach (['#', '1', 'A', 'L', 'Z', '0', 'I'] as $replacement) {
                $inputs[] = substr_replace($valid, $replacement, $position, 1);
            }
        }

        // every letter in the month position
        foreach (range('A', 'Z') as $letter) {
            $inputs[] = substr_replace($valid, $letter, 8, 1);
        }

        // every digit-substitution letter in each of the 7 omocodia positions, plus non-substituting letters
        foreach ([6, 7, 9, 10, 12, 13, 14] as $position) {
            foreach (range('A', 'Z') as $letter) {
                $inputs[] = substr_replace($valid, $letter, $position, 1);
            }
        }

        return array_values(array_unique($inputs));
    }

    /**
     * Deterministic pseudo-random structurally valid 15-character
     * prefixes (own LCG: stable across PHP versions, unlike mt_rand
     * seeding). Check characters are NOT chosen here.
     *
     * @return list<string>
     */
    public static function checksumPrefixes(int $count = 300): array
    {
        $state = 20240601;
        $next = static function (int $modulo) use (&$state): int {
            $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;

            return ($state >> 8) % $modulo;
        };

        $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $digitsOrOmocodia = '0123456789LMNPQRSTUV';
        $months = 'ABCDEHLMPRST';

        $prefixes = [];
        for ($i = 0; $i < $count; $i++) {
            $prefix = '';
            for ($c = 0; $c < 6; $c++) {
                $prefix .= $letters[$next(26)];
            }
            $prefix .= $digitsOrOmocodia[$next(20)].$digitsOrOmocodia[$next(20)];
            $prefix .= $months[$next(12)];
            $prefix .= $digitsOrOmocodia[$next(20)].$digitsOrOmocodia[$next(20)];
            $prefix .= $letters[$next(26)];
            for ($c = 0; $c < 3; $c++) {
                $prefix .= $digitsOrOmocodia[$next(20)];
            }
            $prefixes[] = $prefix;
        }

        return array_values(array_unique([
            ...array_map(static fn (string $code): string => substr($code, 0, 15), self::REALISTIC),
            ...$prefixes,
        ]));
    }

    /**
     * Inputs for canonical-form cases: realistic codes, each single
     * eligible position letter-substituted, all 7 substituted, and a
     * few that exercise normalization and a stale check character.
     * Substitution here only builds INPUTS (the check character is
     * deliberately left stale); canonical forms come from the package.
     *
     * @return list<string>
     */
    public static function canonicalInputs(): array
    {
        $base = 'RSSMRA95E05F205Z';
        $letterFor = 'LMNPQRSTUV';
        $substitute = static function (string $code, array $positions) use ($letterFor): string {
            foreach ($positions as $position) {
                $code[$position] = $letterFor[(int) $code[$position]];
            }

            return $code;
        };

        $inputs = [...self::REALISTIC];
        foreach (self::OMOCODIA_POSITIONS as $position) {
            $inputs[] = $substitute($base, [$position]);
        }
        $inputs[] = $substitute($base, self::OMOCODIA_POSITIONS);
        $inputs[] = $substitute($base, [6, 12]);
        $inputs[] = $substitute($base, [7, 9, 14]);
        $inputs[] = $substitute('RBRRHR93L09Z357P', self::OMOCODIA_POSITIONS);
        $inputs[] = strtolower($substitute($base, [10, 13]));
        $inputs[] = "  {$base}\n";
        $inputs[] = 'RSSMRA95E05F205A'; // stale check character

        return array_values(array_unique($inputs));
    }

    /** Pairs of codes for isEquivalentTo(), as [a, b]. @return list<array{string, string}> */
    public static function equivalencePairs(): array
    {
        return [
            ['RSSMRA95E05F205Z', 'RSSMRA95E05F205Z'],
            ['RSSMRA95E05F205Z', 'RSSMRA95E05F20RU'],
            ['RSSMRA95E05F20RU', 'RSSMRA95E05F205Z'],
            ['RSSMRA95E05F20RU', 'RSSMRA95E0LF205D'],
            ['RSSMRA95E05F205Z', 'rssmra95e05f205z'],
            ['RSSMRA95E05F205Z', 'RSSMRA95E05F205A'], // same person data, stale check character
            ['RSSMRA95E05F205Z', 'RSSMRA95E45F205D'], // different day (female)
            ['RSSMRA95E05F205Z', 'RSSMRA95E05F206X'], // different birthplace digit
            ['RSSMRA95E05F205Z', 'RSSMRA95E05G205Z'], // different birthplace letter
            ['RSSMRA95E05F205Z', 'RSSMAX95E05F205P'], // different name code
            ['RBRRHR93L09Z357P', 'RBRRHR93L09Z357P'],
            ['RBRRHR93L09Z357P', 'RSSMRA95E05F205Z'],
        ];
    }

    /** The 7 omocodia-eligible positions (0-indexed), as documented in the README. */
    public const OMOCODIA_POSITIONS = [6, 7, 9, 10, 12, 13, 14];
}
