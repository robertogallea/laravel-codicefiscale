# Golden corpus export

Exports JSON cases mapping inputs to this package's actual outputs. The Rust
port (`robertogallea/laravel-codicefiscale-rs`) asserts against the file
byte-for-byte. Every output is produced by calling the public 3.x API; nothing
in the script reimplements package logic.

## Regenerate

From a clean checkout of the commit you want to record:

```sh
composer install
php tools/golden-corpus/export.php /home/roberto/code/packages/rust/laravel-codicefiscale/tests/corpus/structural.json
```

The output path is the only argument. Same commit, same bytes. The header
records `working_tree_dirty`; regenerate only when it comes out `false`.

## Format (corpus_format_version 1)

```
{ "header": {...}, "sections": { "<name>": [ case, ... ], ... } }
```

JSON is pretty-printed with 4 spaces, `/` unescaped, non-ASCII escaped as
`\uXXXX`, and a trailing newline. Inputs may contain control characters and
non-ASCII text, so read them as JSON strings, never as raw lines.

Header: `corpus_format_version`, `package`, `package_version` (nearest release
tag reachable from the commit), `git_commit` (full SHA), `working_tree_dirty`,
`error_identifiers`.

### Errors

An error is the exception's short class name (no namespace), e.g.
`InvalidCodiceFiscaleException`, or `null` when there is none. Every name a
section can emit is listed in `header.error_identifiers`.

### Structural sections

| Section | Case fields | API called |
|---|---|---|
| `format` | `input`, `try_from` (normalized value or null), `error` | `CodiceFiscale::tryFrom()`, `from()` |
| `checksum_calculate` | `input` (15 chars), `check_character` | `Checksum::calculate()` |
| `checksum_verify` | `code` (16 chars), `valid` | `Checksum::verify()` |
| `omocodia_canonical` | `input`, `canonical`, `level` | `Omocodia::canonical()`, `level()` (via `CodiceFiscale::from`, so inputs are normalized first) |
| `omocodia_equivalence` | `a`, `b`, `equivalent` | `CodiceFiscale::isEquivalentTo()` |
| `omocodia_variants` | `input`, `scope` (`full` or `sample`), `variants[]` of `index`, `code`, `level` | `Omocodia::variants()` |

`format` only checks structure (shape, case, surrounding whitespace); a wrong
check character is accepted. `checksum_calculate` prefixes are 300
deterministic pseudo-random structurally valid prefixes plus realistic codes.

`omocodia_variants`: `index` is the position in the order the package yields
variants (0 = canonical). With bit 6 the most significant, bit `k` selects
whether eligible position `[6, 7, 9, 10, 12, 13, 14][6 - k]` (0-indexed in the
16-char code) is letter-substituted: index 1 substitutes only position 14,
index 64 only position 6, index 127 all seven. `full` cases hold all 128
variants; `sample` cases hold a spread (canonical, each single position, each
all-but-one, mixed subsets).

## Adding a section

Implement `GoldenCorpus\Section` in `tools/golden-corpus/src/`, register it in
`export.php`, list any new error name in `Corpus::header()`, and add a row to
the table above.

## Test

`tests/Unit/GoldenCorpusExportTest.php` runs the command twice and checks the
output parses, carries the header, is byte-identical, and pins known values.
