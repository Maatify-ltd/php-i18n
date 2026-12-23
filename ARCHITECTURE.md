# Architecture: Maatify I18n

This document describes the architectural boundaries and components of the I18n package (`maatify/php-i18n`). The canonical public, runtime and behavioral contract, including the complete Public Runtime API inventory, is the [Package Reference](I18N_PACKAGE_REFERENCE.md); this file explains how the parts fit together.

## 1. Database Schema

The package owns the tables that manage the translation layer.
It has **no dependency on any Host language table**: language identity is an
exact, nullable, Host-owned `language_code` (see the [Package Reference](I18N_PACKAGE_REFERENCE.md#4-language-code-contract)).

### `maa_i18n_scopes`
*   **Purpose:** Top-level boundaries (e.g., `admin`, `client`).
*   **Columns:** `id`, `code`, `name`, `description`, `sort_order`, `is_active`, `created_at`.

### `maa_i18n_domains`
*   **Purpose:** Functional areas (e.g., `auth`, `products`).
*   **Columns:** `id`, `code`, `name`, `description`, `sort_order`, `is_active`, `created_at`.

### `maa_i18n_domain_scopes`
*   **Purpose:** Governance Mapping (Scope <-> Domain).
*   **Columns:** `id`, `scope_code` (VARCHAR), `domain_code` (VARCHAR), `created_at`.
*   **Constraint:** Unique `(scope_code, domain_code)`.

### `maa_i18n_keys`
*   **Purpose:** Registry of valid translation keys.
*   **Columns:** `id`, `scope` (VARCHAR), `domain` (VARCHAR), `key_part`, `description`, `created_at`.
*   **Constraint:** Unique `(scope, domain, key_part)`.

### `maa_i18n_translations`
*   **Purpose:** Text values, one row per exact `(key_id, language_code)`.
*   **Columns:** `id`, `key_id` (FK -> maa_i18n_keys), `language_code` (`VARCHAR(16) NULL`, binary collation), `language_code_identity` (generated `COALESCE(language_code, '')`), `value`, nullable exact `type` (`VARCHAR(32)`, binary collation), `created_at`, `updated_at`.
*   **Constraint:** Unique `(key_id, language_code_identity)` (NULL-safe); CHECK: `language_code` follows the [exact language-code contract](I18N_PACKAGE_REFERENCE.md#4-language-code-contract); `type` is NULL or non-empty/non-whitespace and <= 32 chars. `type` has no index and is not part of identity.
*   **Semantics:** `NULL` language code = exact unlocalized scope; a code = exact scope of that code. `type` is optional opaque consumer-defined metadata; `value` remains authoritative and is not interpreted. No fallback, default or wildcard. No FK/JOIN to any Host language table.

### `maa_i18n_domain_language_summary`
*   **Purpose:** Synchronous exact-scope aggregation (Derived, non-authoritative).
*   **Columns:** `id`, `scope`, `domain`, `language_code` (nullable), `language_code_identity` (generated), `total_keys`, `translated_count`, `missing_count`.
*   **Constraint:** Unique `(scope, domain, language_code_identity)`.
*   **Semantics:** a row exists only when the exact scope has at least one translation. I18n never knows the Host language list; a Host language with no row is `translated = 0` (the Host composes `missing = total_keys`).

### `maa_i18n_key_stats`
*   **Purpose:** Per-key translated-row counter (Derived). Language-agnostic.
*   **Columns:** `id` (PK), `key_id` (unique FK -> maa_i18n_keys: exactly one stats row per key), `translated_count`, `updated_at`.

### `maa_i18n_language_write_locks`
*   **Purpose:** Internal row locks that serialize writes. It holds no translation data.
*   **Columns:** `id`: slot 0 coordinates summaries, 1 and 2 ordering, 3 to 255 language writes. See the [transaction contract](I18N_PACKAGE_REFERENCE.md#7-transactions-and-concurrency).

### Schema authority
`schema/schema.i18n.sql` is the fresh-install schema authority for the eight core tables, an `id` primary key on each, meaningful column comments, and documented policies, including nullable translation `type` metadata. A Host deployment copy is a projection, never a second design source.

The optional [preview schema](schema/translation-key-preview.sql) adds `maa_i18n_translation_key_previews` on a fresh or existing installation. The table stores selectors and an expiry independently of the core translation tables.

## 1.1 Source topology

**Single Capability** - I18n is the capability; there are no artificial sub-domains. Placement is by responsibility: `Consumer/`, `Management/` (`Command/`, `Criteria/`, `Service/`), `Service/`, `Repository/` (+ `Repository/Mysql/`), `Adapter/PhpDi/`, `DTO/`, `Enum/`, `Exception/`, `ValueObject/`.

## 2. Service Layer

### `I18nGovernancePolicyService`
The policy governs key creation, key renames and domain reads. In `STRICT`, both rows must exist and be active, and the pair must have an assignment. In `PERMISSIVE`, either row may be missing. Any existing inactive row is rejected, and an assignment is required when both exist. See the [governance contract](I18N_PACKAGE_REFERENCE.md#56-governance-policy-and-derived-state-services).

`assertScopeAndDomainAllowedForUsage` performs the key creation and rename checks using SHARE locking reads inside the write transaction.

### Management services (`Management/Service`)
*   `I18nScopeManagementService`, `I18nDomainManagementService`: create (appended to the display order), metadata, active state, **code change**, ordering. A code change locks the governance row `FOR UPDATE`, checks usage with locking reads, then changes the code in one transaction; every usage-creating mutation takes the compatible SHARE locks (scope -> domain -> mapping), so "unused -> usage created -> code changed" can never orphan a reference. Ordering is `maatify/php-persistence` `ScopedOrderingManager`.
*   `I18nScopeDomainManagementService`: assign / unassign with deterministic lock order; the UNIQUE `(scope_code, domain_code)` is the duplicate authority.
*   `TranslationWriteService`: key create / rename / description, atomic translation value/type upsert / delete, language-code re-key that preserves type. Type-only writes do not change derived completeness counts. Duplicate-key races end in `TranslationKeyAlreadyExistsException` (MySQL driver code 1062 only; any other failure propagates unchanged).
*   `I18nScopeReadService`, `I18nDomainReadService`: fail-soft bounded governance lists (all / active scopes; domains assigned to a scope).
*   `I18nManagementReadService`: details and **paginated** lists (`PageResultDTO` of `maatify/php-persistence`; I18n owns only filters / search / mapping) of scopes, domains, assignments, keys, per-key translation summaries, translation grids, per-language values. Every language-facing input is an exact code supplied by the Host.
*   `I18nOperationalReadService`: package-owned counts and coverage facts (key totals, exact-code translated counts, per-scope / per-domain coverage, derived-row count) so the Host never reconstructs I18n semantics by SQL.
*   Inputs with several fields are `Command`s (self-validating, `final readonly`); list / search inputs are `Criteria`.

- `TranslationKeyPreviewService` manages preview state through the optional MySQL repository. Consumers apply the returned snapshot at presentation time after reading cached translations. See the [preview contract](I18N_PACKAGE_REFERENCE.md#81-optional-translation-key-preview).

### Transactions, concurrency, storage failures
*   **Runner-backed operations:** translation writes, scope and domain mutations other than moves, assignments, and full stats rebuilds use `maatify/php-persistence` `TransactionRunnerInterface` (`PdoTransactionRunner`): no outer TX -> the runner owns begin / commit / rollback; active outer TX -> participate only, never commit or roll back the caller's, original `Throwable` preserved. Atomic composition requires the same PDO connection.
- **Scope and domain moves:** `MysqlGovernanceTableSupport` uses `PdoTransactionRunner` around `ScopedOrderingManager`. It checks target existence under the same lock only when the reorder returns `false`. A transaction-control failure from the reorder becomes `I18nStorageException` with its original cause and skips the follow-up read. The transaction owner resolves the connection state.
- **Preview operations:** activation uses `PdoSavepointTransactionRunner` on the Host-supplied PDO. It owns the transaction when none is active and uses an operation-local savepoint in an existing Host transaction. The Host controls the outcome of its outer transaction.
*   **Ordering concurrency:** creates and moves acquire a reserved lock per governance table before invoking Persistence. The lock serializes allocation in an empty table and belongs to the active transaction.
*   **Failure contract:** a genuine "no row" is `null` / empty / `false`. A thrown `PDOException` propagates unchanged; a non-throwing PDO failure state (`prepare` / `execute` / `fetch` failing under a non-exception error mode) becomes `I18nStorageException`. Neither can masquerade as a miss, an empty list or a policy denial. `PDO::ERRMODE_EXCEPTION` is the supported mode.
*   Every package exception implements `Maatify\I18n\Exception\I18nExceptionInterface`; external `PDOException`s are not forced to.

### `TranslationWriteService`
*   **Role:** The Writer.
*   **Responsibility:**
    *   Creates/Renames Keys.
    *   Upserts / Deletes Translations of an exact `?string $languageCode`.
    *   `rekeyLanguageCode(old, new)`: explicit, transactional language-code identity migration (called by the Host when it renames a language code).
*   **Behavior:** Fail-Hard (Throws Exceptions). Validates the [technical language-code rules](I18N_PACKAGE_REFERENCE.md#4-language-code-contract); the Host validates language semantics.

### `TranslationReadService`
*   **Role:** The Reader (Single Value).
*   **Responsibility:** Fetches one key for an exact language scope through value-only (`getValue`) and rich (`getTranslation`) reads. **No fallback**: `null` code reads the unlocalized scope only, a code reads that code only.
*   **Behavior:** Returns `null` on an exact miss or invalid language code. The single-key lookup uses the stored key and translation independently of governance.

### `TranslationDomainReadService`
*   **Role:** The Reader (Bulk).
*   **Responsibility:** Fetches entire domains through value-only (`getDomainValues`) and rich (`getDomainTranslations`) reads, exact scope only (no fallback).
*   **Behavior:** Applies the configured governance policy and returns an empty DTO on a policy denial, invalid language code or a domain with no matching translations. See the [read contract](I18N_PACKAGE_REFERENCE.md#51-consumer-reads-consumer).

### `MissingCounterService`
*   **Role:** The Aggregator.
*   **Responsibility:** Synchronously keeps `maa_i18n_domain_language_summary` (exact-scope rows) and `maa_i18n_key_stats` correct during writes.
*   **Behavior:** Strong Consistency.

### `I18nStatsRebuilder`
*   **Role:** The Repairman (single rebuild owner).
*   **Responsibility:** In one transaction, clears and rebuilds `maa_i18n_domain_language_summary` and `maa_i18n_key_stats` from `maa_i18n_keys` + `maa_i18n_translations` only (SQL-driven, deterministic, no Host language table).
*   **Usage:** Operational recovery only; the Host decides when and how to trigger it.

## 3. Consistency Model

The package utilizes a **Strong Consistency** model.
*   Writes that create or delete translations trigger synchronous updates to `maa_i18n_domain_language_summary`; type-only metadata changes do not alter completeness or key counters.
*   No background queues or eventual consistency.

## 4. Dependencies

*   **Internal:** none on language data. No language registry repository, service, DTO or exception; no FK/JOIN to any language table.
*   **External:** PDO (Database), `maatify/shared-common` (Clock), `maatify/exceptions`, `maatify/php-persistence:^1.1` (transactions, ordering, pagination).
*   **Optional:** `php-di/php-di` + `psr/container` only for `Adapter/PhpDi/I18nBindings` (Composer `suggest`; the Core never loads them).

## 5. Host Responsibilities

The Host owns: the language registry, ID -> code resolution, locale selection, fallback, semantic validation of codes, and composition of language names/icons/active flags with I18n exact-scope counts. When a Host renames a language code it must call `TranslationWriteService::rekeyLanguageCode()` in the same transaction as its own rename; I18n never edits Host language data.

For optional previews, the Host authorizes management operations and selects which requests can use a preview. It bypasses reads and writes in shared page and CDN caches for preview requests.

Mutations that maintain summaries acquire the built-in summary write lock before authoritative changes. Key description updates do not. The owning transaction retains it through commit or rollback, including for a full rebuild.
