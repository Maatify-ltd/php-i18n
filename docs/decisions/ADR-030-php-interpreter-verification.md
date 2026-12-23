# ADR-030 — Verify the PHP interpreter without a security floor

- **Decision ID:** ADR-030
- **Status:** ACTIVE
- **Date:** 2026-12-23
- **Decision Authority:** The Package Owner limited PHP interpreter security to projects in [php-engineering-standards issue 280](https://github.com/Maatify-ltd/php-engineering-standards/issues/280), and directed the adoption of the updated standards here.
- **Scope:** The Composer PHP range, the emulated Composer platform, the PHP versions used for verification, and the CI interpreter check.
- **Canonical Contract / Current Owner:** [composer.json](../../composer.json) for eligibility and [README](../../README.md#requirements) for verified support.
- **Supersedes:** [ADR-029](ADR-029-technical-php-compatibility.md).

## Context

ADR-029 removed security floors from the Composer range but kept them in CI. Each PHP security release could then stop CI here without a change to the package: PHP 8.4.29, 8.5.14 and 8.6.1 were released on 2026-12-17 and left the pinned floors behind. The adopted standards now assign PHP interpreter security to the project that owns the runtime.

## Decision

CI verifies that the actual interpreter is a Stable release of the expected minor, and records its exact patch, before package checks. It applies no security floor, no per-patch security evidence and no policy freshness step, and release qualification does not need them.

The other decisions of ADR-029 continue under this record:

- `require.php` is `^8.4` and `config.platform.php` is `8.4.0`, the lowest version that range admits.
- Unit and Integration run on PHP 8.4, 8.5 and 8.6. Dependencies, Examples and Consumer Verification run on 8.4 and 8.6, the minimum and the latest Stable minor. Quality and Audit run on 8.4.
- The README claims support for a minor only after its CI jobs pass.
- `LanguageCode` lists its trim characters explicitly, so the accepted language codes stay the same on every supported PHP version.

## Rationale

A library does not select the interpreter that runs it. A passing suite is compatibility evidence, not a security certification of a runtime.

## Consequences

A new PHP patch needs no change in this repository. Hosts remain responsible for running a patched PHP version, as the [Usage Guide](../guides/USAGE_GUIDE.md) states. Dependency auditing with `composer audit` is unchanged.
