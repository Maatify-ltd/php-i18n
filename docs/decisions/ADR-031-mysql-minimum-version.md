# ADR-031 — Require MySQL 8.0.17 for the RC.3 schema

- **Decision ID:** ADR-031
- **Status:** ACTIVE
- **Date:** 2026-12-23
- **Decision Authority:** The Package Owner [approved the minimum version](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7984676888) during the Phase 3 contract review on the release roadmap.
- **Scope:** The minimum MySQL server version of the I18n schema.
- **Canonical Contract / Current Owner:** [Package Reference §8](../../I18N_PACKAGE_REFERENCE.md#8-persistence-and-schema).
- **Related:** [ADR-024](ADR-024-exact-language-write-integrity.md).

## Context

ADR-024 selected the `utf8mb4_0900_bin` collation for language codes. MySQL [added that collation in 8.0.17](https://dev.mysql.com/doc/relnotes/mysql/8.0/en/news-8-0-17.html). The published `1.0.0-rc.2` required MySQL without a minimum version, and ADR-024 did not record this effect. The Phase 3 review recorded it as P3-F03.

## Decision

The schema requires MySQL 8.0.17 or later from `1.0.0-rc.3`. MySQL 8.4 remains the version exercised by the Package verification.

## Rationale

The collation compares trailing spaces, which exact language identity needs. Supporting older servers would mean redesigning how language codes are stored, for versions that the Package has never verified.

## Contract classification

The change is **`BREAKING`** under Public Contract Evolution §4 for a Host that runs RC.2 on an older server. It is not recorded as `BREAKING_REQUIRED` under §4.4, because a compatible storage design was not shown to be infeasible. The Package Owner accepted this break for `1.0.0-rc.3`. The decision does not extend to other contracts or to later releases.

## Consequences

A Host on an older server upgrades MySQL before it applies the RC.3 schema, or stays on RC.2. On such a server the migration stops at its first `ALTER TABLE`, before it changes any stored table. The [Usage Guide](../guides/USAGE_GUIDE.md#rc3-schema-upgrade) and the [CHANGELOG](../../CHANGELOG.md) state the requirement, and the release notes carry it.
