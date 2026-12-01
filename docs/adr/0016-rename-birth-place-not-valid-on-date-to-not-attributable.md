# The attributability failure is named `birth_place_not_attributable`; the old name is a deprecated alias until 4.0

ADR-0011 made the semantic birthplace check an *attributability* test, and `CONTEXT.md` lists "valid on the birth date" as a term to avoid, yet the failure kept the name `birth_place_not_valid_on_date` (enum case `BirthPlaceNotValidOnDate`, translation key, enum value). The name described the rule ADR-0011 replaced. From 3.3 the case is `ValidationError::BirthPlaceNotAttributable`, its value and translation key are `birth_place_not_attributable`, and the `en`/`it` lang files carry the new key only. (#127)

## Considered options

- **Keep the old name** (ADR-0011's choice): rejected - the glossary and the code disagree, and the Rust port's corpus had to carry a renaming map for it.
- **A second enum case with the old value**: rejected - `BirthPlaceNotValidOnDate !== BirthPlaceNotAttributable`, so `match` arms and `===` comparisons would silently miss one of the two, and `Validator` could only ever return one.
- **A constant alias** (chosen): PHP enums cannot alias cases, but they can hold constants, and a constant may point at a case.

## Consequences

- `ValidationError::BirthPlaceNotValidOnDate` is a `public const` equal to `self::BirthPlaceNotAttributable`: the same instance, so `===`, `match`, `in_array(..., true)` and `instanceof` against it keep working for callers upgrading. It is marked `@deprecated` (a docblock tag, which PHPStan and IDEs honour; the `#[Deprecated]` attribute needs PHP 8.4 and the package supports ^8.2) and is removed in 4.0. Limits of the alias: `cases()` does not list it, and `ValidationError::tryFrom('birth_place_not_valid_on_date')` returns null, because the backing value changed. A caller that persisted the old string must map it itself.
- **Translation overrides.** The package's lang files are loaded into the `codicefiscale` namespace, and Laravel merges an app's `lang/vendor/codicefiscale/{locale}/validation.php` over them. Because the package no longer ships the old key, finding `codicefiscale::validation.birth_place_not_valid_on_date` in the translator can only mean an app override. `CodiceFiscaleRule` and the `codice_fiscale` string rule (both through `Laravel\Translation\ValidationMessages`) use that message when it exists for the current (or fallback) locale, and the new key otherwise. The old key therefore wins when an app defines both; apps should delete it when they adopt the new one. Overrides are resolved per locale, so an old-key override in `it` does not leak into `en`.
- The fallback and the constant are removed together in 4.0.
- The golden corpus exporter emits the new name natively; its header no longer carries a `validation_error_mapping`, only `validation_error_names`.
- ADR-0011's statement that the case "keeps its name and `birth_place_not_valid_on_date` value" is superseded by this ADR.
