# Changelog

All notable changes to `laravel-codicefiscale` are documented here. This file starts at 3.0.0 - see the [GitHub releases](https://github.com/robertogallea/laravel-codicefiscale/releases) for the 1.x/2.x history.

## 3.3.1

### Fixed

- `CodiceFiscale` now encodes to JSON as its string value. Previously `json_encode()` gave `{}`, so a model using `CodiceFiscaleCast` returned `"fiscal_code": {}` from `toJson()` and in JSON responses. A client that worked around the empty object now receives a string.

### Upgrade note (also applies to 3.3.0)

- **Upgrading from 3.2 or earlier: drain your queues and clear cached values that hold a `ValidationError` before you deploy.** PHP serializes an enum by its case name, and the `BirthPlaceNotValidOnDate` constant is not a case. A queued job or cache entry written before 3.3.0 that contains `ValidationError::BirthPlaceNotValidOnDate` therefore cannot be unserialized: the job fails and the cache read throws. Other cases are not affected.

## 3.3.0

### Changed

- The attributability failure is now named `birth_place_not_attributable`: `ValidationError::BirthPlaceNotAttributable`, with that value and translation key in the bundled `en` and `it` files. The name `birth_place_not_valid_on_date` described the on-date rule ADR-0011 replaced. See `docs/adr/0016-rename-birth-place-not-valid-on-date-to-not-attributable.md`. ([#127](https://github.com/robertogallea/laravel-codicefiscale/issues/127))
- **Apps that published or overrode `lang/vendor/codicefiscale/*/validation.php` keep working**: an override of the old `birth_place_not_valid_on_date` key still supplies the message, until 4.0. Rename the key to `birth_place_not_attributable` when convenient (the old key wins if you define both).

### Deprecated

- `ValidationError::BirthPlaceNotValidOnDate` - use `ValidationError::BirthPlaceNotAttributable`. It remains as a constant that is the very same instance, so comparisons and `match` keep working; removed in 4.0. `ValidationError::tryFrom('birth_place_not_valid_on_date')` no longer resolves, as the backing value changed. The old translation key's fallback is removed in 4.0 too.

## 3.2.0

v2 parity: every birthplace code 2.3.1's default decoder resolved (10,670 codes, 283 of them foreign) is known to 3.x again. **Run `php artisan codice-fiscale:update-places` after upgrading.** The new codes are written to your database only by the import. A published `config/codicefiscale.php` keeps working, because the new source URLs fall back to the package defaults.

### Fixed

- 45 foreign birthplace codes that 2.3.1 resolved, and that no downloadable source carries, are no longer `unknown_birth_place`: retired codes of recoded countries (e.g. `Z136` Georgia, now `Z254`) and ceased territories and dependencies (e.g. `Z244` Vietnam del Sud, `Z800` Dipendenze canadesi). `codice-fiscale:update-places` now also writes them from a fixed list shipped with the package (`Data\RetiredBirthPlaces`); a downloaded source that carries one of these codes always wins. Their `ForeignBirthPlace::country()` is the former ISO code of the ceased entity or the code of the state the territory belongs to today. See `docs/adr/0012-retired-codes-with-no-source-ship-as-a-fixed-list.md` and `docs/adr/0013-foreign-birthplace-country-code-is-never-null.md`. ([#122](https://github.com/robertogallea/laravel-codicefiscale/issues/122))
- 30 more foreign birthplace codes that 2.3.1 resolved are no longer `unknown_birth_place`: 24 territories MAECI lists with no `CODAT` or not at all (e.g. `Z113` Gibilterra, `Z402` Groenlandia, `Z518` Porto Rico) and six ceased states (e.g. `Z135` Unione Sovietica, `Z118` Jugoslavia). `codice-fiscale:update-places` now also downloads ISTAT's "Storico Paesi esteri" report (Situas report 469; configurable as `codicefiscale.sources.historical_countries`, with the package default used when a previously published config lacks the key). ISTAT fills the codes MAECI lacks and leaves MAECI's rows unchanged, with one exception: `Z501`, which MAECI reassigned to Aruba, resolves as "Antille olandesi" (`ANT`), the meaning the tax authority still uses. `Z221` Hong Kong resolves too. See `docs/adr/0014-istat-historical-foreign-countries-supplements-maeci.md`. ([#123](https://github.com/robertogallea/laravel-codicefiscale/issues/123))
- 559 Italian municipality codes that 2.3.1 resolved, and that ANPR's comuni archive lacks, are no longer `unknown_birth_place` ([#124](https://github.com/robertogallea/laravel-codicefiscale/issues/124)):
  - **489 comuni suppressed between 1866 and 1923** (e.g. `A073` Agliate, merged into Carate Brianza in 1869). `codice-fiscale:update-places` now also downloads ISTAT's "Elenco comuni soppressi e non ricostituiti" report (Situas report 128, fetched page by page because ISTAT's public endpoint cuts the full report short; the base URL is configurable as `codicefiscale.sources.suppressed_municipalities`, with the package default used when a previously published config lacks the key) and imports the codes ANPR lacks. ANPR keeps every code it carries, unchanged. These codes now carry their real suppression date, so a codice fiscale carrying one is reported as `birth_place_not_valid_on_date`: a two-digit birth year never resolves before 1900, and nobody born after the suppression was born there. See `docs/adr/0015-istat-suppressed-comuni-supplement-anpr.md`.
  - **70 codes no downloadable source carries**: comuni from 1860s and 1920s-1950s mergers ANPR omits (e.g. `M205` Zunico, `I366` Santo Stefano al Mare con Castellaro), places that survive only as frazioni (most of the `M215`-`M252` block, e.g. `M215` Balbido), second codes of comuni that still exist (e.g. `M219` Bono, SS, now `A977`), and places in territory ceded after 1947 (e.g. `M293` Veglia). These are now written from the fixed list in `Data\RetiredBirthPlaces`, with an open-ended era, so they always validate. Their `DomesticBirthPlace::istatCode()` is an empty string, since they have no ISTAT code. `D178` resolves as "CRODO MOZZIO", not 2.3.1's "CROGNALETO". See `docs/adr/0012-retired-codes-with-no-source-ship-as-a-fixed-list.md`.

### Added

- `Data\RetiredBirthPlaces`, with `foreign()` and `domestic()`: the fixed list of retired birthplace codes no downloadable source carries. Each domestic entry records the source of its name and province (ADR-0012).
- Config keys `codicefiscale.sources.historical_countries` (ISTAT report 469) and `codicefiscale.sources.suppressed_municipalities` (the base URL of ISTAT report 128, fetched page by page).
- A v2-parity regression test. The offline layer runs with the suite. The network layer imports the live sources and runs weekly in the `V2 parity` workflow (`vendor/bin/pest --group=network`).

### Changed

- `codice-fiscale:update-places` now downloads four sources: ANPR, ISTAT's suppressed-comuni report, MAECI and ISTAT's historical foreign-countries report. It retries a download up to three times after a dropped connection or a server error, and also retries an ISTAT report page that arrives cut short. A client error fails the command at once. A failed download leaves the existing data untouched.
- A codice fiscale carrying one of the 489 suppressed comuni above is now reported as `birth_place_not_valid_on_date` instead of `unknown_birth_place`.
- `DomesticBirthPlace::istatCode()` can now return an empty string, for a retired code with no ISTAT code.

## 3.1.0

### Changed

- Semantic validation, `ParsedCodiceFiscale::birthPlace()` and the default century tie-breaker now judge a `BirthPlaceCode` by **attributability** rather than validity on the birth date: a code instituted *after* the birth date is accepted, because the tax authority assigns codes as of issue time - someone born in 1951 in San Felice (BZ, `H837`) whose code was issued after the 1974-09-18 merger legitimately carries `I603` (Senale-San Felice), and was previously rejected with `birth_place_not_valid_on_date`. `ValidationError::BirthPlaceNotValidOnDate` keeps its name and value but is now reported only when every era of the code ended before the birth date; the bundled `en`/`it` messages are reworded accordingly. `birthPlace()` returns the era valid on the birth date or, failing that, the earliest one instituted after it. See `docs/adr/0011-birthplace-attributability-not-on-date-validity.md`. ([#117](https://github.com/robertogallea/laravel-codicefiscale/issues/117))

### Added

- `BirthPlaceRepository::eras(BirthPlaceCode): list<BirthPlace>` - every era-record of a code, oldest first. **Custom `BirthPlaceRepository` implementations must add this method**; the bundled Eloquent and composite repositories already do.

### Deprecated

- `BirthPlaceRepository::existedEver()` - use `eras($code) !== []` instead. Still implemented by the bundled repositories and still required by the contract in 3.x; removed in 4.0. ([#120](https://github.com/robertogallea/laravel-codicefiscale/issues/120))

## 3.0.1

### Fixed

- `codice-fiscale:update-places` no longer imports municipalities/foreign countries whose ANPR/MAECI source row carries an unparseable code (e.g. ANPR's `"ND"` placeholder on ~12 long-superseded, pre-1928-merger comuni) - such rows are now skipped at import time, and any already-imported invalid row is pruned automatically on the next run. Previously an invalid persisted code crashed `BirthPlaceRepository::search()`/`find()` entirely with an uncaught `InvalidBirthPlaceCodeException`/`InvalidCountryCodeException` the moment it matched; `EloquentBirthPlaceRepository` now also skips such a row defensively rather than throwing, as a second line of defense. ([#115](https://github.com/robertogallea/laravel-codicefiscale/issues/115))

## 3.0.0

3.0 is a ground-up rewrite, and an intentional, clean break from 2.x with no compatibility shims. See [UPGRADE.md](UPGRADE.md) for a complete call-by-call migration table.

### Added

- A small, framework-agnostic domain core (`Robertogallea\CodiceFiscale`) with no Laravel dependency, separate from a `Robertogallea\CodiceFiscale\Laravel` integration layer.
- An immutable `CodiceFiscale` value object, constructed via `from()`/`tryFrom()`, that can only ever hold a structurally valid code.
- `Generator`, taking a `Person` DTO (real `DateTimeImmutable`, `BirthPlaceCode`, `Gender` enum) instead of loosely-typed positional arguments.
- `Parser`, decoding a `CodiceFiscale` into `surnameCode()`/`nameCode()` (honestly named as encoded fragments, not real names), birth date/gender/birthplace, with automatic reference-date resolution of the ambiguous two-digit birth year.
- `Validator`, with independently-callable format/checksum/semantics tiers and a `ValidationResult` carrying every applicable `ValidationError`, instead of one exception at a time.
- `Matcher`, comparing a `CodiceFiscale` against a `Person`/`PartialPerson` and reporting matched/mismatched/skipped fields explicitly.
- `Omocodia`, exposing `canonical()`, `variants()` (all 128 combinations), and `isEquivalentTo()`.
- A `BirthPlace` domain backed by real ANPR (Italian municipalities) and MAECI (foreign countries) government data, with genuine historical validity windows - a renamed or merged municipality now resolves correctly against a birth date from before the change.
- A `codice-fiscale:update-places` artisan command that downloads both datasets into the consuming application's own dedicated SQLite database - never bundled with the package, never touching the host application's primary database.
- `CodiceFiscaleCast` (Eloquent attribute casting), `CodiceFiscaleRule::make()->matching(...)` (fluent cross-field validation), and a Faker provider - all rebuilt on the new core API.
- Restored, localized (`en`/`it`) validation error messages.

### Removed

- The entire 2.x API (`robertogallea\LaravelCodiceFiscale\*`) - no backward-compatibility shims. See [UPGRADE.md](UPGRADE.md).
- Bundled birthplace data - nobody had verified the redistribution terms of the source datasets, so shipping a converted copy meant redistributing it under this package's own unverified authority.

### Note for early adopters

If you were requiring the pre-release `dev-dev` branch directly, switch to `^3.0` now that a tagged release exists.
