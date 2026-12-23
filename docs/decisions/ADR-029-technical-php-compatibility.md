# ADR-029 — Declare technical PHP compatibility separately from security floors

- **Decision ID:** ADR-029
- **Status:** SUPERSEDED
- **Date:** 2026-12-23
- **Decision Authority:** The Package Owner selected `^8.4` and the CI matrix on the [release roadmap](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7971906637).
- **Scope:** The Composer PHP range, the emulated Composer platform, and the PHP versions used for verification.
- **Canonical Contract / Current Owner:** [composer.json](../../composer.json) for eligibility and [README](../../README.md#requirements) for verified support.
- **Superseded By:** [ADR-030](ADR-030-php-interpreter-verification.md).

## Context

The published `1.0.0-rc.2` requires `>=8.4.27 <8.5.0 || >=8.5.12 <8.6.0`. Those patch bounds are earlier PHP security floors, not technical needs of the code. The adopted standards now keep security floors in the PHP Runtime Security Standard and use `require.php` for technical compatibility only. The previous range also excludes PHP 8.6.

## Decision

- `require.php` is `^8.4` and `config.platform.php` is `8.4.0`, the lowest version that range admits.
- CI checks the actual interpreter against the pinned security policy before package checks. PHP 8.6 has no canonical floor, so the check records official `php.net` branch evidence and requires at least `8.6.1`.
- Unit and Integration run on PHP 8.4, 8.5 and 8.6. Dependencies, Examples and Consumer Verification run on 8.4 and 8.6, the minimum and the latest Stable minor. Quality and Audit run on 8.4.
- The README claims support for a minor only after its CI jobs pass.

## Rationale

A security floor changes with each PHP security release. Encoding it in a library range forces a package release for a Host runtime concern and blocks interpreters that the code supports. The Host owns its interpreter patch level.

## Consequences

The range is wider than in `1.0.0-rc.2`, and every PHP version that release admitted remains eligible. Composer no longer rejects an interpreter below a security floor, so the Usage Guide tells Hosts to run a patched version. Eligibility for a later PHP 8 minor is not a support claim.

PHP 8.6 adds form feed to the default characters of `trim()`. `LanguageCode` therefore lists its trim characters explicitly, so the language codes accepted under [Package Reference §4](../../I18N_PACKAGE_REFERENCE.md#4-language-code-contract) stay the same on every supported PHP version.
