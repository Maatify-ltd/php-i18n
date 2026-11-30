# ADR-027 — Validate scope and domain move input in I18n

- **Decision ID:** ADR-027
- **Status:** ACTIVE
- **Date:** 2026-11-30
- **Decision Authority:** The Package Owner chose to convert the exception (option B of finding P2-F02) during the Phase 2 standards review on the [release roadmap](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7263840011). The [external review of PR #38](https://github.com/Maatify-ltd/php-i18n/pull/38#issuecomment-7264509320) required this durable record.
- **Scope:** Input validation and the reported exception type for `moveToPosition()` of `I18nScopeManagementService`, `I18nDomainManagementService`, `MysqlScopeRepository` and `MysqlDomainRepository`.
- **Canonical Contract / Current Owner:** [Package Reference §5.3, §5.11 and §6.2](../../I18N_PACKAGE_REFERENCE.md#53-governance-management-managementservice).

## Context

The published `1.0.0-rc.2` accepted a non-positive id or position in scope and domain moves and passed it to Persistence Ordering. Persistence then raised `Maatify\PhpPersistence\Ordering\Exception\InvalidOrderingOperationException`. The Package Reference did not list that type, while the other governance operations reject a non-positive raw ID with `I18nInvalidArgumentException` before repository access. A test in RC.2 asserted the Persistence type. The Phase 2 review recorded the leak as [P2-F02](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7263459520) under Package Building §7 and §8.

The alternative was to document the Persistence type and keep the RC.2 behavior. The Package Owner chose validation in I18n.

## Decision

The scope and domain management services reject a non-positive id, and then a non-positive position, with `I18nInvalidArgumentException` before they call the repository or the transaction runner. The built-in MySQL repositories apply the same check before any SQL, transaction, or lock. The messages use the existing `notPositive('id')` and `notPositive('position')` factories. A request with both values invalid reports the id.

The public signatures stay unchanged. `ScopeRepositoryInterface` and `DomainRepositoryInterface` document the positive-input expectation and the behavior of the built-in implementation. They do not impose the check or the exception type on existing Host implementations. The services still validate before calling any implementation.

## Rationale

I18n owns the validation contract of its public entry points. The other governance operations already report this input class through the package exception hierarchy. Raising the package type removes an undocumented dependency exception from the I18n contract. Rejecting the input before storage also avoids starting a transaction or taking the ordering lock for a request that cannot succeed.

## Contract classification

The thrown exception type is part of the published `1.0.0-rc.2` contract (`PUBLISHED_PRE_STABLE`) under Public Contract Evolution §3.1, even though the Package Reference did not name it. The change is classified **`BREAKING`** under §4: a caller that catches `InvalidOrderingOperationException` around these calls no longer catches the failure. It is not `BREAKING_REQUIRED` under §4.4, because documenting the Persistence type was a compatible alternative. The Package Owner selected this change over that alternative for `1.0.0-rc.3`. The decision does not extend to other contracts or to later releases.

## Consequences

Valid moves, return values, and the storage and settlement errors under [ADR-026](ADR-026-stable-persistence.md) are unchanged. For a non-positive id or position, the observable differences from `1.0.0-rc.2` are:

- The type changes from `InvalidOrderingOperationException` to `I18nInvalidArgumentException`. The message changes to `I18n input "id" must be a positive integer.` or `I18n input "position" must be a positive integer.`. The error code remains the `maatify/exceptions` `INVALID_ARGUMENT` code.
- The failure now implements `I18nExceptionInterface` and no longer implements `PhpPersistenceExceptionInterface`, so handlers of either marker see a different result.
- The rejection happens before a transaction, the ordering lock or any SQL. In `1.0.0-rc.2`, the I18n runner started its own transaction, when none was active, before Persistence rejected the input.

Migration: replace a handler of `InvalidOrderingOperationException` around these calls with `I18nInvalidArgumentException`. A handler of `Maatify\Exceptions\Exception\Validation\ValidationMaatifyException` still matches, because both types extend it. This does not make the change compatible for handlers of the Persistence type or its marker.

The [CHANGELOG](../../CHANGELOG.md) records the change for `1.0.0-rc.3`. The release-contract review classifies it under Public Contract Evolution with the other RC.2 differences and carries it into the release notes.
