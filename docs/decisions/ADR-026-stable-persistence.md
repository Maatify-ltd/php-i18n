# ADR-026 — Adopt Stable PHP Persistence Major 1

- **Decision ID:** ADR-026
- **Status:** ACTIVE
- **Date:** 2026-11-29
- **Decision Authority:** The Package Owner authorized adopting Stable Persistence 1.0.0 and implementing the agreed Phase 3 scope on the [release roadmap](https://github.com/Maatify-ltd/php-i18n/issues/28).
- **Scope:** Shared PDO capabilities in `maatify/php-i18n`, with the existing public runtime and Host transaction contracts.
- **Canonical Contract / Current Owner:** [Package Reference](../../I18N_PACKAGE_REFERENCE.md).
- **Supersedes:** [ADR-023](ADR-023-persistence-rc2-pin.md).

## Context

Published [Persistence 1.0.0](https://packagist.org/packages/maatify/php-persistence#v1.0.0) at `c6aeab8863aa34a43387d0698c42e50841cfa263` is the first compatible Stable release for the shared APIs used here. The [consumer compatibility study](https://github.com/Maatify-ltd/php-i18n/issues/27#issuecomment-7247679597) records the comparison with RC.2 and the selection of replacement and retained paths.

## Decision

Require `maatify/php-persistence:^1.0` with Composer minimum stability `stable` and prefer-stable enabled. Keep the current I18n PHP requirements. Use the published Persistence APIs for raw Ordering and Offset Pagination, transaction participation, and preview savepoints.

At the Scope and Domain move boundary, translate Persistence `TransactionExecutionException` from `moveWithinScope()` into `I18nStorageException` with the original cause. Preserve thrown PDO exception identity and the surrounding transaction runner's error behavior. On a settlement error, skip the target-existence read and leave the decision about the surrounding transaction and connection state to the owner. This applies the [DEC-034 consumer condition](https://github.com/Maatify-ltd/php-i18n/issues/27#issuecomment-7245079720).

Use Persistence's static sort profiles for the Grid's two sort keys. [ADR-025](ADR-025-deterministic-translation-grid-ordering.md) continues to govern tie-breakers, statement-local sort length, and session ownership. I18n retains its SQL, mappings, scope/domain locks, exact language identity, and changed-row semantics. The existing raw PDO gateway and transaction participation contracts stay in use.

## Consequences

A fresh consumer can require the I18n RC with its own RC allowance while resolving Persistence transitively as Stable. Verify the actual lowest and latest eligible dependency resolutions and exercise the public contracts in a separate Composer root. Previously published I18n artifacts retain their original dependency constraints. Consumers that store Persistence enum cases as native PHP serialized data should follow the [Persistence RC.2 migration guide](https://github.com/Maatify-ltd/php-persistence/blob/c6aeab8863aa34a43387d0698c42e50841cfa263/PHP_PERSISTENCE_PACKAGE_REFERENCE.md#16-rc2-sort-direction-migration).
