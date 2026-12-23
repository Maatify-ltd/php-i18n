# ADR-028 — Require Persistence 1.1 for committed owned transactions

- **Decision ID:** ADR-028
- **Status:** ACTIVE
- **Date:** 2026-12-23
- **Decision Authority:** The Package Owner chose to [wait for the published Persistence fix](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7265106756) and raise the dependency floor to it, then [authorized this change](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7971906637).
- **Scope:** Shared PDO capabilities, the public runtime and Host transaction contracts, and the RC.2 cache migration in `maatify/php-i18n`.
- **Canonical Contract / Current Owner:** [Package Reference](../../I18N_PACKAGE_REFERENCE.md#7-transactions-and-concurrency).
- **Supersedes:** [ADR-026](ADR-026-stable-persistence.md).

## Context

Persistence 1.0.0 ends an owned transaction with `PDO::commit()`. The session setting `completion_type` changes what that means. With `CHAIN`, MySQL opens another transaction after the commit, so later I18n writes join it as if the Host owned it and are lost when the connection closes. With `RELEASE`, MySQL closes the session after the first commit. I18n reported success in the first case without committing the later writes. The Phase 2 review recorded this as [P2-F01](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7263459520).

[Persistence 1.1.0](https://github.com/Maatify-ltd/php-persistence/releases/tag/v1.1.0) at `41bf988a10af522168de18a835947309b03b8376` ends owned transactions on `PDO` and `Pdo\Mysql` with `AND NO CHAIN NO RELEASE`. The range `^1.0` in ADR-026 still admits 1.0.0.

## Decision

Require `maatify/php-persistence:^1.1`. I18n adds no transaction workaround and does not change the Host's `completion_type`.

The other decisions of ADR-026 continue under this record:

- Composer minimum stability is `stable` with prefer-stable. Raw Ordering, Offset Pagination, transaction participation and preview savepoints use the published Persistence APIs.
- At the Scope and Domain move boundary, Persistence `TransactionExecutionException` from `moveWithinScope()` becomes `I18nStorageException` with the original cause. A thrown PDO exception keeps its identity. A settlement error skips the target-existence read and leaves the surrounding transaction and connection to their owner, under the [DEC-034 consumer condition](https://github.com/Maatify-ltd/php-i18n/issues/27#issuecomment-7245079720).
- The Grid uses Persistence static sort profiles, and [ADR-025](ADR-025-deterministic-translation-grid-ordering.md) governs its ordering. I18n keeps its SQL, mappings, locks, exact language identity, changed-row semantics and raw PDO gateway.
- The [approved RC.2 cache migration](ADR-026-stable-persistence.md#approved-rc2-cache-migration) is unchanged. The [Usage Guide](../guides/USAGE_GUIDE.md) carries its instructions.

The PHP requirement is decided separately in [ADR-030](ADR-030-php-interpreter-verification.md).

## Rationale

The defect belongs to the shared transaction mechanism, and Package Building §11 places it there. A dependency floor must include the fixes the package relies on. The adopted Persistence API is unchanged in 1.1.0.

## Consequences

A Host that directly requires exactly Persistence 1.0.0 must allow 1.1.0 or later. No public I18n signature or stored data changes.

A `PDO` subclass keeps its own `commit()` and `rollBack()` calls in Persistence, so the session setting still applies to it. A Host that passes a subclass must use `completion_type = NO_CHAIN` on that connection. The Package Reference states this condition.

`SessionCompletionTypeTest` covers the three settings on MySQL. Dependency verification exercises both the lowest and the latest eligible Persistence versions.
