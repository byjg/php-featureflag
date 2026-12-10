# Changelog - Version 7.0

## Breaking Changes

- `FeatureFlagSelector::whenFlagIs()` no longer matches a flag added without a value
  (`FeatureFlags::addFlag('flag')`, value `null`). It matches the exact value only, as documented; use
  `whenFlagIsSet()` for a flag without a value. `isMatch($flagName)` called without a value now returns
  `false` for a `whenFlagIs()` selector.
- `#[FeatureFlagAttribute('flag', '0')]` (and `''`) now requires that exact value. It was treated as
  "flag is set" and matched any value.
- `FeatureFlagSelector::stopPropagation()` now stops **every** handler that would run after it in the same
  `dispatch()`, whatever its flag. Before, it only skipped the later selectors of the same flag, and the handlers
  of other flags still ran. Code that stops one flag's handlers and expects other flags' handlers to keep running
  must drop `stopPropagation()` or order the selectors so the stopping one runs last.
- With the default `SearchOrder::Selector`, handlers now run in the order they were added. Before, they were
  grouped by flag: added as `s1(a)`, `s2(b)`, `s3(a)` they ran `s1, s3, s2`; now they run `s1, s2, s3`.
  `SearchOrder::FeatureFlags` and `SearchOrder::Custom` still group by flag.
- `SearchOrder::Custom` now follows the order of the list given to `withSearchOrder()`:
  `['feature-4', 'feature-2']` runs `feature-4`'s handlers first. Before, the list only filtered, and handlers
  ran in the order the flags were defined with `FeatureFlags::addFlag()`.
- `FeatureFlagDispatcher` keeps its selectors in one list in the order they were added. The protected methods
  `addSelector()`, `addSelectorSet()`, `dispatchQueryingFlags()`, `dispatchQuerySelector()`, `match()`,
  `matchSelector()` and `matchSelectorArray()` were removed; subclasses that override them must move to
  `dispatch()` or the new protected `selectorsByFlag()`, `firstSelector()` and `isMatch()`.

## Bug Fixes

- `FeatureFlagDispatcher::addClass()` registered private and protected **static** methods carrying
  `#[FeatureFlagAttribute]`, which then failed with "Call to private method" on dispatch. Only public methods
  are registered now, as documented.
- `FeatureFlagSelector::whenFlagIs()` matched a flag that has no value (`null`).
- `FeatureFlagDispatcher::addClass()` used `empty()` on the attribute value, so `'0'` meant "flag is set".
  It now checks for `null`.
- `SearchOrder::Custom` copied the listed flags and their values when `withSearchOrder()` was called, so a flag
  added or changed afterwards was not seen by `dispatch()`. The flags are now read on every `dispatch()`.
- `withSearchOrder()` switched the search order before validating its arguments, so after the exception the
  dispatcher was left in `Custom` mode with no flags and dispatched nothing. It now validates first.
- Removed the unused `FeatureFlagDispatcher::dispatchQueryCustom()` (protected, never called).
- Under `SearchOrder::Custom`, a `FeatureFlagSelectorSet` matched only when all of its flags were in the list.
  Only its first flag needs to be listed now; the values of the others are read when it is matched.
- A `FeatureFlagSelectorSet` checked only its first condition on its first flag; a second `whenFlagIs()` /
  `whenFlagIsSet()` on that same flag was ignored. Every condition is checked now.

## Requirements

- `psr/container` constraint is now `^1.0|^2.0`; the `^3.0` it also allowed does not exist.
- PHP 8.3, 8.4, 8.5 and 8.6 are now supported: `"php": ">=8.3 <8.7"`.
  The previous `<8.6` upper bound excluded PHP 8.6, since `<8.6` is exclusive.

## Toolchain

- PHPUnit updated to `^12.5`.
- Psalm is installed as `psalm/phar` (`^6.16`) instead of `vimeo/psalm`.

  `vimeo/psalm` lists the PHP versions it supports and no published release includes
  8.6, so as a dev dependency it made `composer install` fail on the 8.6 build job
  before any test ran. `psalm/phar` requires only `php ^8.2` and bundles its own
  dependencies, so it installs on every PHP version in the matrix and cannot conflict
  with the project's. Psalm itself still refuses to *run* on 8.6, which is why the
  Psalm job uses 8.5. `composer psalm` runs it.

  PHPUnit 13 is deliberately **not** used. It requires PHP `>=8.4.1`, which would
  break the 8.3 floor.

## Continuous Integration

- The build matrix now includes PHP 8.6.
- The Psalm job now runs on PHP 8.5. Psalm declares
  `~8.1.31 || ~8.2.27 || ~8.3.16 || ~8.4.3 || ~8.5.0` and therefore does not run on
  PHP 8.6.

## Housekeeping

- `phpunit.xml.dist` renamed to `phpunit.xml`.
