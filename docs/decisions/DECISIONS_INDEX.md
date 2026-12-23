# Decisions Index

Current decision discovery for `maatify/php-i18n`. Decision rationale remains in each linked record; current public behavior is owned by the canonical contract listed below.

| Decision ID | Title | Status | Scope / Concern | Decision Record | Canonical Contract / Current Owner | Supersedes | Superseded By |
|---|---|---|---|---|---|---|---|
| ADR-018 | String codes for scope and domain identity | ACTIVE | Scope/domain persistence identity | [Decision record](ADR-018-string-codes-instead-of-fk-in-i18n.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md) | — | — |
| ADR-019 | Host-owned exact nullable language code | ACTIVE | Translation language identity, exact scope, and re-keying | [Decision record](ADR-019-host-owned-exact-language-code-in-i18n.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md) | — | — |
| ADR-020 | Nullable translation type metadata contract | ACTIVE | Translation type validation, persistence, and consumer reads | [ADR-020](ADR-020-nullable-translation-type-metadata.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md) | — | — |
| ADR-021 | Shared Persistence RC trial | SUPERSEDED | Ordering, Pagination, and Transactions | [ADR-021](ADR-021-persistence-rc-trial.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md) | — | ADR-023 |
| ADR-022 | Optional translation key preview | ACTIVE | Preview management, persistence, authorization, and transactions | [ADR-022](ADR-022-optional-translation-key-preview.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md#81-optional-translation-key-preview) | — | — |
| ADR-023 | Pin the verified Persistence RC.2 | SUPERSEDED | Ordering, Pagination, and Transactions | [ADR-023](ADR-023-persistence-rc2-pin.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md) | ADR-021 | ADR-026 |
| ADR-024 | Exact language write integrity | ACTIVE | Language-code identity and MySQL translation write locks | [ADR-024](ADR-024-exact-language-write-integrity.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md) | — | — |
| ADR-025 | Deterministic translation grid ordering | ACTIVE | Translation grid pagination within a scope and domain | [ADR-025](ADR-025-deterministic-translation-grid-ordering.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md#translation-grid-ordering) | — | — |
| ADR-026 | Adopt Stable PHP Persistence Major 1 | SUPERSEDED | Shared PDO capability eligibility, Ordering error mapping, and RC.2 native cache migration | [ADR-026](ADR-026-stable-persistence.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md) | ADR-023 | ADR-028 |
| ADR-027 | Validate scope and domain move input in I18n | ACTIVE | Input validation and exception type of scope and domain `moveToPosition()` | [ADR-027](ADR-027-validate-governance-move-input.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md#53-governance-management-managementservice) | — | — |
| ADR-028 | Require Persistence 1.1 for committed owned transactions | ACTIVE | Persistence floor, shared PDO capability eligibility, Ordering error mapping, and RC.2 native cache migration | [ADR-028](ADR-028-persistence-owned-transaction-end.md) | [Package Reference](../../I18N_PACKAGE_REFERENCE.md#7-transactions-and-concurrency) | ADR-026 | — |
| ADR-029 | Declare technical PHP compatibility separately from security floors | ACTIVE | Composer PHP range, emulated platform, and PHP verification matrix | [ADR-029](ADR-029-technical-php-compatibility.md) | [composer.json](../../composer.json) and [README](../../README.md#requirements) | — | — |
