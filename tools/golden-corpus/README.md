# Golden corpus export

Exports JSON cases mapping inputs to this package's actual outputs. Each port
of the package asserts against the files byte-for-byte. Every output is
produced by calling the public 3.x API; nothing in the script reimplements
package logic.

## Ports

| Port | Parity version | Parity commit | Status |
|---|---|---|---|
| `robertogallea/laravel-codicefiscale-rs` | 3.3.0 | `a66afc919befbb6b8e5a038d39ee76759959687c` | |
| `robertogallea/laravel-codicefiscale-go` | 3.3.0 | `a66afc919befbb6b8e5a038d39ee76759959687c` | in progress |

The parity commit is the one whose export the port holds; the `git_commit` in
the corpus header records it.

## Regenerate

From a clean checkout of the commit you want to record:

```sh
composer install
php tools/golden-corpus/export.php <port-repo>/<corpus-dir>
```

The only argument is an output directory. It receives two files that a port's
tests can consume independently:

- `structural.json`: no birthplace data needed (format, checksum, omocodia).
- `domain.json`: everything that needs the birthplace dataset (below).

Same commit, same bytes. The header records `working_tree_dirty`; regenerate
only when it comes out `false`. The fixture files named in `domain.json`'s
header are copied byte-for-byte next to the corpora (a `fixtures/` directory)
so a port rebuilds the same dataset without access to this repository.

## Format (corpus_format_version 1)

```
{ "header": {...}, "sections": { "<name>": [ case, ... ], ... } }
```

JSON is pretty-printed with 4 spaces, `/` unescaped, non-ASCII escaped as
`\uXXXX`, and a trailing newline. Inputs may contain control characters and
non-ASCII text, so read them as JSON strings, never as raw lines.

Header, in both files: `corpus_format_version`, `corpus` (`structural` or
`domain`), `package`, `package_version` (nearest release tag reachable from the
commit), `git_commit` (full SHA), `working_tree_dirty`, `error_identifiers`.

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

## Domain corpus (`domain.json`)

Every case runs against one repository: the package's own
`codice-fiscale:update-places` command, run in an in-memory SQLite on the
recorded fixture files (HTTP faked, so no network), through the container's
`BirthPlaceRepository`. The header lists the inputs under `fixtures`
(`role`, repository-relative `path`, `sha256`) and the order the sources are
merged under `import`. `fixtures` is the four fixture files, in `tests/Fixtures/`: ANPR
comuni, ISTAT suppressed comuni, MAECI stati esteri, ISTAT historical countries
(the ones each port copies). The retired-code fixed list,
`src/Data/RetiredBirthPlaces.php`, is source code, not a fixture: it is listed
apart under `fixed_lists`, is not copied, and each port holds its own copy,
which the `dataset` section checks record by record. The suppressed-comuni
fixture is a `{"resultset": [...]}` file; the exporter serves it to the
importer page by page, but a port's parser reads the file as it is.

Header extras: `fixtures`, `fixed_lists`, `import`, `conventions`, `validation_error_names`
and `validation_error_order`. Conventions: dates are `YYYY-MM-DD` strings; an
open-ended era has `valid_to: null` (no sentinel); `valid_to` is exclusive.

### Error names

Validation errors are emitted as the package's `ValidationError` value, with no
renaming (the pre-3.3 `birth_place_not_valid_on_date` became
`birth_place_not_attributable` in the package, #127).
`header.validation_error_names` lists the names. Generation errors are
exception short names, as in the structural corpus.

### Sections

Reference date: every `parsing`, `validation` and `matching` case carries the
`reference_date` the birth year is resolved against (the package's
`DefaultBirthDateResolver` is given it explicitly), so nothing depends on
today. `max_age` is the resolver's maximum age.

| Section | Case fields | API called |
|---|---|---|
| `dataset` | one record per era: `kind` (`domestic`/`foreign`), `code`, `name`, `province`, `istat_code`, `country_code`, `valid_from`, `valid_to` | `BirthPlaceRepository::eras()` over every imported code |
| `birthplaces` | `code`, `birth_date`, `eras[]`, `attributable`, `attributable_era` (record or null), `valid_on_birth_date` (record or null) | `eras()`, `BirthPlaceAttributability::era()`, `find()` |
| `name_search` | `query`, `on`, `limit`, `results[]` (records) | `BirthPlaceRepository::search()` |
| `parsing` | `input`, `reference_date`, `max_age`, `surname_code`, `name_code`, `gender`, `birth_month`, `birth_day`, `birth_place_code`, `is_omocodia`, `possible_birth_years`, `birth_date`, `birth_year`, `birth_place` | `Parser::parse()` with `DefaultBirthDateResolver($maxAge, $referenceDate)` |
| `validation` | `input`, `reference_date`, `max_age`, `valid`, `errors[]` | `Validator::validate()` |
| `generation` | `first_name`, `last_name`, `birth_date`, `birth_place`, `gender`, `code`, `error` | `Generator::generate()` |
| `matching` | `input`, `reference_date`, `person` (`first_name`, `last_name`, `birth_date`, `birth_place`, `gender`, each null when absent), `matches`, `matched[]`, `mismatched[]`, `skipped[]` | `Matcher::match()` with a `PartialPerson` |

Notes:

- `dataset` is ordered domestic before foreign, then by code (byte order),
  then by `valid_from`. `eras` are oldest first. `istat_code` is `""` for a
  retired domestic code (it has none) and null for a foreign one.
- `attributable_era` is the era valid on the birth date, else the earliest one
  instituted after it, else null. `valid_on_birth_date` is the era valid
  exactly on it; it is null for an attributable code whose era starts later.
- `name_search` results come in the package's order: open-ended eras first,
  then later `valid_to`, then later `valid_from`; domestic and foreign are
  merged under that one order. Queries whose order that key does not fully
  determine are refused at export time, so the order is always reproducible.
  Matching ignores case and accents, drops every character that is not a
  letter, an apostrophe or a space (so a bilingual `San Felice/St. Felix`
  matches `felice/st`), and is a substring match on the normalized name.
- `parsing`: `birth_date`/`birth_year`/`birth_place` are null when no candidate
  is plausible; `birth_place` is the attributable era of the code for the
  resolved birth date. Codes with a wrong check character parse fine.
- `validation`: `errors` is in the package's order. A malformed string yields
  `["invalid_format"]` alone; otherwise `invalid_checksum`, `invalid_date`, then
  `unknown_birth_place` or `birth_place_not_attributable` (never with
  `invalid_date`: no date, nothing to attribute).
- `generation`: `birth_place` is the raw input string (it is normalized to
  upper case and trimmed first); an input that is not a letter and three
  digits gives `code: null` and `error: "InvalidBirthPlaceCodeException"`. The
  package's `CodiceFiscaleGenerationException` is never thrown today, and a
  name with no letters encodes as `X`s rather than failing.
- `matching`: fields are named `first_name`, `last_name`, `birth_date`,
  `birth_place`, `gender`, listed in the package's order (last name first).

## Adding a section

Implement `GoldenCorpus\Section` in `tools/golden-corpus/src/`, register it in
`export.php` under the corpus it belongs to, list any new error name in that
corpus's `error_identifiers` there, and add a row to the matching table above.

## Test

`tests/Unit/GoldenCorpusExportTest.php` runs the command twice and checks both
files parse, carry their header, are byte-identical across runs, and pin known
values (the domain ones are worked out from the ADRs and the fixtures, not
recomputed by the exporter).
