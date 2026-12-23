# I18n Package Reference

The canonical reference for the stable public, runtime and behavioral contract of `maatify/php-i18n`, including the complete Public Runtime API inventory.

- **Where to start:** [README.md](README.md) (overview, installation, quick usage) and [docs/guides/USAGE_GUIDE.md](docs/guides/USAGE_GUIDE.md) (integration walkthroughs).
- **What this file does not own:** Composer facts (package identity, PHP and extension requirements, dependencies, autoload, scripts) are owned by [composer.json](composer.json). They are summarized here only where they explain runtime behavior.

The API below describes the `1.0.0-rc.3` artifact. See the [`1.0.0-rc.2` Package Reference](https://github.com/Maatify-ltd/php-i18n/blob/v1.0.0-rc.2/I18N_PACKAGE_REFERENCE.md) for that release.

## 1. Package Facts

| Fact | Value |
|---|---|
| Composer identity | `maatify/php-i18n` |
| Root namespace | `Maatify\I18n\` (PSR-4, `src/`) |
| Distribution state | Release Candidate artifact `1.0.0-rc.3` was unpublished at preparation. At preparation, Release Candidate [`1.0.0-rc.2`](https://packagist.org/packages/maatify/php-i18n#v1.0.0-rc.2) was available on Packagist. No Published Stable release or Stable support line existed at preparation. |
| Form today | Standalone Composer package / standalone repository. Everything in this file applies to the repository root. |
| PHP | See the exact constraints in [composer.json](composer.json). |
| Persistence | Package-owned MySQL schema of eight core `maa_i18n_*` tables ([schema/schema.i18n.sql](schema/schema.i18n.sql)) through `PDO` |
| Shared mechanics | Transactions, display ordering and pagination come from `maatify/php-persistence`; the clock contract comes from `maatify/shared-common`; exceptions extend `maatify/exceptions` |
| Optional integration | PHP-DI adapter `Maatify\I18n\Adapter\PhpDi\I18nBindings`; `php-di/php-di` and `psr/container` are Composer `suggest` entries, never runtime requirements |

## 2. Scope and Non-Goals

I18n is the **translation layer**: governed, structured translation keys; exact-scope translation values; fail-soft runtime reads; management reads; operational counts and coverage facts.

It deliberately does **not**:

- own a language registry, languages table, locale selection, text direction, active flags or fallback configuration (Host concerns, see [section 4](#4-language-code-contract) and [section 11](#11-host-owned-responsibilities));
- apply any fallback, default or wildcard when a translation is missing;
- load files (PHP arrays, JSON, gettext) or render templates; values are opaque strings;
- cache anything (the Host caches and invalidates);
- delete keys (no `deleteKey` exists);
- ship a migration framework, a CLI, framework bindings or HTTP surfaces;
- manage the lifecycle of the database connection.

## 3. Source Topology and Ownership

**Source topology: Single Capability.** I18n itself is the capability; there are no artificial sub-domains. Placement under `src/` is by responsibility:

| Directory | Responsibility |
|---|---|
| `Consumer/` | Runtime exact reads (`Service/`) and their result DTO (`DTO/`) |
| `Management/` | `Command/` (write intents), `Criteria/` (list/search inputs), `Service/` (management writes, management reads, operational reads, stats rebuild, translation writes, optional preview management) |
| `Service/` | Package-wide governance policy and derived-state maintenance |
| `Repository/` | Persistence contracts; `Repository/Mysql/` holds their PDO/MySQL implementations |
| `Adapter/PhpDi/` | The optional PHP-DI wiring |
| `DTO/` | Result DTOs (`final readonly`, `JsonSerializable`) |
| `Enum/`, `Exception/`, `ValueObject/` | Enums, exceptions, the `LanguageCode`, `TranslationType`, and `PreviewTarget` value objects |

### 3.1 What the Package owns and enforces

| Concept | Table | Package-enforced invariant |
|---|---|---|
| Scope | `maa_i18n_scopes` | unique `code`; appended display order; code change only while unused |
| Domain | `maa_i18n_domains` | unique `code`; appended display order; code change only while unused |
| Domain-scope assignment | `maa_i18n_domain_scopes` | unique `(scope_code, domain_code)` |
| Translation key | `maa_i18n_keys` | unique `(scope, domain, key_part)`. The configured [governance policy](#56-governance-policy-and-derived-state-services) applies when creating or renaming a key |
| Translation | `maa_i18n_translations` | unique `(key_id, language_code_identity)`; at most one value per exact language scope of a key; nullable `type` is not identity |
| Domain language summary (derived) | `maa_i18n_domain_language_summary` | rebuildable from keys + translations; maintained synchronously |
| Key statistics (derived) | `maa_i18n_key_stats` | exactly one row per key; rebuildable |

### 3.2 What the Host owns

The language registry, the identity and lifecycle of languages, ID-to-code resolution, locale selection, fallback, semantic validation of language codes, caching, authorization, and the database connection. I18n stores a language code as an opaque external identity: it never interprets, validates semantically, creates or deletes a language.

### 3.3 Field classes per persisted entity

| Entity | Stable identity | Mutable business fields | Lifecycle | Ordering |
|---|---|---|---|---|
| Scope / Domain | `id`; `code` (changeable only through `changeCode` while unused) | `name`, `description` | `is_active` (no soft delete, no delete) | `sort_order`, only through `moveToPosition` |
| Assignment | `(scope_code, domain_code)` | none | assign / unassign (hard delete of the mapping row) | none |
| Key | `id`; `(scope, domain, key_part)` | `description`; `(scope, domain, key_part)` through `renameKey` | none (keys are never deleted by the Package) | none |
| Translation | `id`; `(key_id, exact language code)` | `value`, nullable exact `type`; the code only through `rekeyLanguageCode` | created by upsert, hard-deleted by `deleteTranslation` | none |

Generic updates never change stable identity: metadata updates cannot change a `code`, and a translation upsert cannot change its language code.

## 4. Language-Code Contract

The language is an exact, nullable, Host-owned `language_code`.

- `null` is the **exact unlocalized scope**. It is not a wildcard, a default or "all languages".
- A non-null code is the **exact scope of that code**. Reading `'ar'` never returns an `'ar-EG'`, `'en'` or `null`-scope value; reading `null` never returns a language row.
- **No fallback, default or wildcard** exists anywhere in the Package.
- **No normalization:** codes are stored as given; MySQL compares codes using `utf8mb4_0900_bin` (NO PAD). `'ar'`, `'AR'`, and `'ar '` are distinct identities.
- **Technical validity only:** a non-null code must be valid UTF-8, contain 1–16 characters (`LanguageCode::MAX_LENGTH`), and be neither Unicode whitespace-only nor empty under RC.2's PHP `trim()` check (NUL, horizontal tab, line feed, vertical tab, carriage return and space). The check preserves accepted bytes exactly. For example, NUL followed by a non-breaking space remains a valid exact code. Whether the code names a real, active or supported language is Host policy and is never checked.
- **Invalid code:** writes and command construction throw `InvalidLanguageCodeException`; consumer reads (`TranslationReadService`, `TranslationDomainReadService`) are fail-soft and return `null` or an empty DTO. Repository storage failures propagate; they are never converted into misses ([section 6.3](#63-storage-failure-contract)).
- **Empty value:** the empty string is a valid, authoritative translation value. It is not a missing translation.
- **Identity:** `(key_id, language_code)` is unique and NULL-safe through the generated `language_code_identity` column.

### 4.1 Nullable translation type (ADR-020)

`type` is optional metadata stored on each authoritative translation row. `NULL` means no type metadata is declared. Every valid non-null value is an exact, opaque, consumer-defined token: it must not be empty or whitespace-only and may contain at most 32 characters. The Package does not trim, lowercase or otherwise normalize it. Consumers define the meaning of their own tokens, such as `client.rich-copy`.

The type is independent of `language_code`, translation identity, fallback and missing/completeness semantics. `language_code = NULL` remains the exact unlocalized scope; `value = ''` remains a present authoritative translation; an existing row with `type = NULL` is distinct from a missing row. Type-only updates do not change translated/missing counts, summary rows or key statistics. Language-code re-keying preserves the stored type.

The Package does not define, reserve, enumerate, whitelist, interpret, normalize or assign behavior to any `type` value. Translation values remain opaque strings. I18n does not trust, render, sanitize or transform HTML, and consumers own output-context escaping and sanitization.

## 5. Public Runtime API

The Public Runtime API is exactly the set of types listed in this section. Everything else under `src/`, and everything outside `src/` (tests, examples, consumer harness, scripts, Docker files), is not part of it ([section 5.12](#512-not-public-api)).

All services, commands, criteria and DTOs are `final readonly`. Services are constructed explicitly (constructor injection of repository contracts and a `TransactionRunnerInterface`); the optional PHP-DI adapter is described in [section 5.11](#511-repository-contracts-mysql-implementations-and-php-di-adapter).

### 5.1 Consumer reads (`Consumer/`)

Fail-soft: no exception for a data miss.

| Type | Method | Result |
|---|---|---|
| `Consumer\Service\TranslationReadService` | `getValue(?string $languageCode, string $scope, string $domain, string $key): ?string` | the exact value, `''` when the stored value is empty, `null` for an unknown key, a missing exact translation or an invalid code |
| `Consumer\Service\TranslationReadService` | `getTranslation(?string $languageCode, string $scope, string $domain, string $key): ?TranslationValueDTO` | exact `value` and nullable `type`; `null` for an unknown key, missing exact translation or invalid code |
| `Consumer\Service\TranslationDomainReadService` | `getDomainValues(?string $languageCode, string $scope, string $domain): TranslationDomainValuesDTO` | `key_part => value` of the exact scope; empty when the `(scope, domain)` is not readable under the policy, has no keys, or the code is invalid |
| `Consumer\Service\TranslationDomainReadService` | `getDomainTranslations(?string $languageCode, string $scope, string $domain): TranslationDomainTranslationsDTO` | `key_part => TranslationValueDTO` for rows in the exact scope; missing rows are absent |
| `Consumer\DTO\TranslationValueDTO` | `string $value`, `?string $type` | one exact translation; content remains opaque |
| `Consumer\DTO\TranslationDomainValuesDTO` | `get(string $keyPart): ?string`, `all(): array`, `$values` | the value-only compatibility result |
| `Consumer\DTO\TranslationDomainTranslationsDTO` | `get(string $keyPart): ?TranslationValueDTO`, `all(): array`, `$translations` | the rich typed bulk result |

Constructors: `TranslationReadService(TranslationKeyRepositoryInterface, TranslationRepositoryInterface)`; `TranslationDomainReadService(TranslationKeyRepositoryInterface, TranslationRepositoryInterface, I18nGovernancePolicyService)`.

Domain reads apply the configured governance policy. Deactivating a scope or domain preserves existing keys and translations. A domain read that sees the inactive scope or domain returns an empty result. Single-key reads can still retrieve an exact stored translation.

When the built-in MySQL repositories share one PDO connection, point reads obtain the exact key identity and translation in one statement, and domain reads include the configured governance rules in the same statement as the key and translation. Under `READ COMMITTED` and `REPEATABLE READ`, MySQL reads both from the same snapshot, including inside a Host transaction. `getValue` returns only the value, and `getTranslation` also returns the type. Custom repositories can implement `ExactTranslationReadRepositoryInterface` for joined key and translation reads or `GovernedDomainReadRepositoryInterface` to include compatible governance sources. Hosts using custom split repositories own the consistent snapshot across those sources.

### 5.2 Translation writes (`Management\Service\TranslationWriteService`)

Constructor: `(TransactionRunnerInterface, TranslationKeyRepositoryInterface, TranslationRepositoryInterface, I18nGovernancePolicyService, MissingCounterService)`. Fail-hard.

| Method | Result | Throws |
|---|---|---|
| `createKey(CreateKeyCommand): int` | id of the new key | `ScopeNotAllowedException`, `DomainNotAllowedException`, `DomainScopeViolationException`, `TranslationKeyAlreadyExistsException`, `TranslationKeyCreateFailedException` |
| `renameKey(RenameKeyCommand): void` | renames and/or moves a key to a target allowed by the configured governance policy and preserves the id and translations | governance exceptions above, `TranslationKeyNotFoundException`, `TranslationKeyAlreadyExistsException` |
| `updateKeyDescription(int $keyId, string $description): void` | updates the description of an existing key. An unchanged stored value is a successful no-op | `I18nInvalidArgumentException` for a non-positive keyId, `TranslationKeyNotFoundException` for a missing key |
| `upsertTranslation(UpsertTranslationCommand): int` | id of the translation row; a new row refreshes derived layers, while a type-only update does not alter counts | `TranslationKeyNotFoundException`, `TranslationUpsertFailedException` |
| `deleteTranslation(?string $languageCode, int $keyId): void` | deletes the exact scope's row if present; deleting a missing row is a no-op | `I18nInvalidArgumentException` for a non-positive keyId, `InvalidLanguageCodeException`, `TranslationKeyNotFoundException` |
| `rekeyLanguageCode(string $oldCode, string $newCode): int` | number of re-keyed translations; `0` when both codes are equal | `InvalidLanguageCodeException`, `LanguageCodeAlreadyInUseException` |

`rekeyLanguageCode` moves every translation of `$oldCode` to `$newCode`, recomputes the affected derived summary rows, and refuses (nothing merged, nothing lost) when `$newCode` already owns translations. The built-in MySQL repository checks the destination with a current read while holding write locks for both codes. The Host performs its own language rename in the same transaction ([section 7](#7-transactions-and-concurrency)).

### 5.3 Governance management (`Management\Service`)

All constructors take a `TransactionRunnerInterface` first. Fail-hard.

| Type | Methods |
|---|---|
| `I18nScopeManagementService(tx, ScopeRepositoryInterface, DomainScopeRepositoryInterface, TranslationKeyRepositoryInterface)` | `create(CreateScopeCommand): int`, `updateMetadata(UpdateScopeMetadataCommand): void`, `setActive(int $id, bool $isActive): void`, `changeCode(int $id, string $newCode): void`, `moveToPosition(int $id, int $position): void` |
| `I18nDomainManagementService(tx, DomainRepositoryInterface, DomainScopeRepositoryInterface, TranslationKeyRepositoryInterface)` | the same five methods for domains |
| `I18nScopeDomainManagementService(tx, ScopeRepositoryInterface, DomainRepositoryInterface, DomainScopeRepositoryInterface)` | `assign(string $scopeCode, string $domainCode): void`, `unassign(string $scopeCode, string $domainCode): void` |

- `create` returns the new id and appends the display position (a position is never an input).
- Direct raw IDs accepted by these services (`setActive`, `changeCode` and `moveToPosition`) and the `moveToPosition` position must be positive; otherwise `I18nInvalidArgumentException` is thrown before repository access.
- `changeCode` throws `I18nInvalidArgumentException` for a non-positive id, an empty new code or one longer than 32 (scope) or 64 (domain) characters; `ScopeInUseException` / `DomainInUseException` when the current code is used by an assignment or a key; `ScopeAlreadyExistsException` / `DomainAlreadyExistsException` when the new code is taken; `ScopeNotFoundException` / `DomainNotFoundException` for an unknown positive id.
- `moveToPosition` is delegated to `maatify/php-persistence` ordering (positions are clamped); an unknown id throws `ScopeNotFoundException` / `DomainNotFoundException`.
- `assign` / `unassign` throw `ScopeNotFoundException`, `DomainNotFoundException`, and respectively `DomainScopeAlreadyAssignedException` / `DomainScopeNotAssignedException`.
- `updateMetadata` and `setActive` throw `ScopeNotFoundException` / `DomainNotFoundException` for an unknown positive id. On an existing row, an unchanged stored value is a successful no-op, including when MySQL accepts input that produces the same stored metadata.

### 5.4 Management reads (`Management\Service`)

Read-only. A requested identity that does not exist is an exception; lists do not check that the parent scope or domain has a record.

`I18nManagementReadService(ScopeRepositoryInterface, DomainRepositoryInterface, DomainScopeRepositoryInterface, TranslationKeyRepositoryInterface, TranslationQueryRepositoryInterface)`:

| Method | Result | Throws |
|---|---|---|
| `getScope(int $id)`, `getScopeByCode(string $code)` | `ScopeDTO` | `I18nInvalidArgumentException` for a non-positive id; `ScopeNotFoundException` |
| `searchScopes(ScopeListCriteria)` | `PageResultDTO<ScopeDTO>` | |
| `getDomain(int $id)` | `DomainDTO` | `I18nInvalidArgumentException` for a non-positive id; `DomainNotFoundException` |
| `searchDomains(DomainListCriteria)` | `PageResultDTO<DomainDTO>` | |
| `searchScopeDomains(ScopeDomainListCriteria)` | `PageResultDTO<DomainAssignmentDTO>` (every domain with its `assigned` flag for one scope) | |
| `isDomainAssigned(string $scopeCode, string $domainCode)` | `bool` | |
| `listDomainOptionsForScope(string $scopeCode)` | `DomainOptionCollectionDTO` (`code`, `name` of the assigned domains, for selectors) | |
| `getKey(int $keyId)` | `TranslationKeyDTO` | `I18nInvalidArgumentException` for a non-positive keyId; `TranslationKeyNotFoundException` |
| `searchKeys(KeyListCriteria)` | `PageResultDTO<TranslationKeyDTO>` | |
| `pageDomainKeySummaries(DomainKeySummaryCriteria)` | `PageResultDTO<KeyTranslationSummaryDTO>` | |
| `pageDomainTranslationGrid(DomainTranslationGridCriteria)` | `PageResultDTO<TranslationGridRowDTO>` | |
| `pageLanguageTranslationValues(LanguageTranslationValuesCriteria)` | `PageResultDTO<LanguageTranslationValueDTO>` | |

Also public:

- `I18nScopeReadService(ScopeRepositoryInterface)`: `listScopes(): ScopeCollectionDTO`, `listActiveScopes(): ScopeCollectionDTO` (bounded governance lists in display order).
- `I18nDomainReadService(DomainRepositoryInterface, DomainScopeRepositoryInterface)`: `listDomainsForScope(string $scopeCode): DomainCollectionDTO` (active domains assigned to the scope code, in display order; the existence and active state of the scope record are not checked, and the result is empty when no assignment leads to an active domain).

`PageResultDTO` and `PageRequest` (in the `Maatify\PhpPersistence\Pagination` namespace tree) are owned by `maatify/php-persistence` (`^1.1`); I18n supplies filters, search, count alignment, row mapping and the sort keys below.

| List | Allowed `sortBy` keys | Default sort |
|---|---|---|
| scopes, domains, scope-domain assignments | `id`, `code`, `name`, `is_active`, `sort_order`, `created_at` | `sort_order` ascending, tie-break `id` |
| keys of a scope | `id`, `domain`, `key_part`, `created_at` | `id` |
| per-key summaries | `id`, `key_part`, `missing_count` | `key_part` ascending |
| translation grid | `key_part`, `language_code` | `key_part` ascending |
| per-language values | `key_id`, `scope`, `domain`, `key_part` | `key_id` ascending |

Pagination normalization (page and page-size bounds, unknown sort key fallback) follows `maatify/php-persistence`.

Every language-facing criteria input is an **exact code supplied by the Host**. I18n never reads a Host language table: the Host decides which codes are measured and composes names, ordering and activity itself.

#### Translation grid ordering

The grid uses the sort key and primary direction resolved by `maatify/php-persistence`. With `key_part` as the primary sort key, including the default and unknown-key fallback, the grid breaks ties with `language_code ASC`. With `language_code` as the primary sort key, the grid breaks ties with `key_part ASC` for both primary directions. Key parts follow `utf8mb4_unicode_ci`, and exact language codes follow `utf8mb4_0900_bin`.

On MySQL 8.4.6 with the Package schema, the grid data query uses a statement-local `SET_VAR(max_sort_length=2048)` hint for every sort mode. This lets MySQL compare the full `utf8mb4_unicode_ci` weights of a `VARCHAR(128)` key part. The count queries use the Host session settings. The data query uses 2048 for its execution even if the Host chose another value. MySQL restores the original session setting when the statement ends.

Within a scope and domain, this gives each grid cell a distinct position, including cells with no translation. Correcting the sort can change page membership or row order where the previous query tied distinct cells. Ordering is stable across page requests over unchanged data and criteria. Concurrent changes can shift offset pages. The weight limit is verified for MySQL 8.4.6 and this schema. Changes to the engine, collation or column length require the limit and hint support to be verified again.

### 5.5 Operational reads (`Management\Service\I18nOperationalReadService`)

Constructor: `(I18nOperationalStatsRepositoryInterface)`. Read-only; the Host composes these exact-code facts with its own language data and does not reconstruct them by SQL over Package tables.

| Method | Result |
|---|---|
| `totalKeyCount(): int` | number of translation keys |
| `translatedCountByLanguageCode(): list<I18nLanguageCodeCountDTO>` | translated keys per exact scope from the derived summary; a scope with no translation has no entry (its count is `0`); the unlocalized scope appears with `languageCode === null` |
| `keyCountByScope(): list<I18nStatCountDTO>` | keys per scope, most keys first, for scopes that have keys (`label` is the scope `name`) |
| `summaryRowCount(): int` | rows held by the derived language summary (rebuild reporting) |
| `scopeKeyCoverage(string $scopeCode): ScopeKeyCoverageDTO` | `totalKeys` of the domains assigned to the scope and the translated count per exact non-null code (`translatedByLanguage`) |
| `domainCoverage(string $scopeCode, string $languageCode): list<DomainCoverageDTO>` | per-domain `totalKeys` / `translatedCount` of one scope for one exact code, most missing first then display order; domains of the scope that have keys only. Throws `I18nInvalidArgumentException` when `$languageCode` violates the [technical language-code rules](#4-language-code-contract); accepted values remain exact |

Classification: I18n is **In Scope** for Operational Read / Reporting because it owns persisted governance, key and translation state; the surface above is its stable read contract. Intentionally unsupported: time-window or per-user dimensions, per-language names or ordering, and "languages with zero translations" (the Host language universe is unknown to I18n).

### 5.6 Governance policy and derived-state services

| Type | Role |
|---|---|
| `Service\I18nGovernancePolicyService(ScopeRepositoryInterface, DomainRepositoryInterface, DomainScopeRepositoryInterface, I18nPolicyModeEnum $mode = STRICT)` | `assertScopeAndDomainAllowed(string $scope, string $domain): void`, `assertScopeAndDomainAllowedForUsage(...)` (takes SHARE locks; requires an active transaction), `isScopeAndDomainReadable(...): bool`. `STRICT` (default and the production setting) requires an existing, active scope, an existing, active domain and an assignment. `PERMISSIVE` allows a missing scope or domain during migration and development. It rejects any known inactive scope or domain and requires an assignment when both rows exist. Throws `ScopeNotAllowedException`, `DomainNotAllowedException`, `DomainScopeViolationException` |
| `Service\MissingCounterService(DomainLanguageSummaryRepositoryInterface, TranslationKeyRepositoryInterface, KeyStatsRepositoryInterface)` | Maintains derived layers inside the caller's transaction: `onKeyCreated`, `onTranslationCreated`, `onTranslationDeleted`, `onLanguageCodeRekeyed`, `onKeyMoved`. Key IDs must be positive; invalid IDs throw `I18nInvalidArgumentException` before repository access. Translation and language-code re-key callbacks validate codes through `LanguageCode`; `null` in nullable translation callbacks is the exact unlocalized scope, valid codes pass through unchanged, and invalid codes throw `InvalidLanguageCodeException` before repository access. It is composed into `TranslationWriteService`. The legacy `onKeyDeleted` callback returns without updating summaries when the key is already absent. Use the full rebuild after an authorized direct deletion |
| `Management\Service\I18nStatsRebuilder(TransactionRunnerInterface, DomainLanguageSummaryRepositoryInterface, KeyStatsRepositoryInterface)` | `fullRebuild(): void` clears and rebuilds both derived tables from keys and translations in one transaction (SQL-driven, idempotent). Operational recovery only |

### 5.7 Commands (`Management\Command`)

Self-validating `final readonly` intents. Invalid input throws `I18nInvalidArgumentException` (or `InvalidLanguageCodeException` for a language code) at construction, before any storage is touched.

| Command | Fields (limits) |
|---|---|
| `CreateScopeCommand` | `code` (1-32), `name` (1-64), `?description = null`, `isActive = true` |
| `CreateDomainCommand` | `code` (1-64), `name` (1-128), `?description = null`, `isActive = true` |
| `UpdateScopeMetadataCommand` | `id` (> 0), `?name` (1-64), `?description`; `null` leaves a field untouched, at least one must change |
| `UpdateDomainMetadataCommand` | `id` (> 0), `?name` (1-128), `?description`; same rule |
| `CreateKeyCommand` | `scope` (1-32), `domain` (1-64), `key` (1-128), `?description` (<= 255) |
| `RenameKeyCommand` | `keyId` (> 0), `scope`, `domain`, `key` (same limits as `CreateKeyCommand`) |
| `UpsertTranslationCommand` | `?languageCode` (exact; `null` = unlocalized), `keyId` (> 0), `value` (any string, including `''`), `?type` (required argument; `null` or a validated exact token of at most 32 characters) |

### 5.8 Criteria (`Management\Criteria`)

All carry a `PageRequest $page = new PageRequest()`. Empty required codes and non-positive supplied ID filters throw `I18nInvalidArgumentException`. Language-code criteria accept non-null codes under the [exact language-code contract](#4-language-code-contract) and reject invalid codes with `I18nInvalidArgumentException`. List filters require a PHP list of code strings and allow an empty list. They preserve case and every character of the supplied code.

| Criteria | Inputs |
|---|---|
| `ScopeListCriteria`, `DomainListCriteria` | `globalSearch`, positive `id`, `code`, `name`, `isActive` |
| `ScopeDomainListCriteria` | `scopeCode` (required), `globalSearch`, positive `id`, `code`, `name`, `isActive`, `assigned` |
| `KeyListCriteria` | `scopeCode` (required), `globalSearch`, positive `id`, `domainLike`, `keyPartLike` |
| `DomainKeySummaryCriteria` | `scopeCode`, `domainCode`, `languageCodes` (exact technically valid codes to measure), `globalSearch`, positive `keyId`, `keyPart`, `onlyMissing` |
| `DomainTranslationGridCriteria` | `scopeCode`, `domainCode`, `languageCodes`, `globalSearch`, `globalSearchLanguageCodes` (exact technically valid codes whose Host metadata matched a free-text search), positive `keyId`, `keyPartLike`, `valueLike` |
| `LanguageTranslationValuesCriteria` | `languageCode` (required, exact and technically valid), `globalSearch`, positive `id`, `scopeLike`, `domainLike`, `keyPartLike`, `valueLike` |

### 5.9 Result DTOs (`DTO\`, `Consumer\DTO\`)

`final readonly`, `JsonSerializable`; collection DTOs also implement `IteratorAggregate` and expose `items` and `isEmpty()`.

| DTO | Fields |
|---|---|
| `TranslationKeyPreviewDTO` | `id`, `expiresAt`, `targets`. JSON uses `expires_at` as an ISO 8601 timestamp with microseconds and targets with `scope`, `domain`, and nullable `key`. |
| `ScopeDTO` | `id`, `code`, `name`, `?description`, `isActive`, `sortOrder`, `createdAt` |
| `DomainDTO` | `id`, `code`, `name`, `?description`, `isActive`, `sortOrder`, `createdAt` |
| `DomainAssignmentDTO` | `id`, `code`, `name`, `?description`, `isActive`, `sortOrder`, `assigned` |
| `DomainOptionDTO` | `code`, `name` |
| `ScopeCollectionDTO`, `DomainCollectionDTO`, `DomainOptionCollectionDTO`, `TranslationKeyCollectionDTO`, `TranslationCollectionDTO` | `items` |
| `TranslationKeyDTO` | `id`, `scope`, `domain`, `key` (the key part), `?description`, `createdAt` |
| `TranslationDTO` | `id`, `keyId`, `?languageCode`, `value`, `?type`, `createdAt`, `?updatedAt` |
| `TranslationUpsertResultDTO` | `id`, `created` |
| `KeyTranslationSummaryDTO` | `id`, `keyPart`, `?description`, `totalLanguages` (number of distinct supplied codes), `missingCount` |
| `TranslationGridRowDTO` | `?translationId`, `keyId`, `keyPart`, `?description`, `languageCode`, `?value`, `?type` (`null` value and ID = missing translation) |
| `LanguageTranslationValueDTO` | `keyId`, `scope`, `domain`, `keyPart`, `?translationId`, `?value`, `?type`, `createdAt` (the key's creation time when the translation is missing), `?updatedAt` |
| `Consumer\DTO\TranslationValueDTO` | `value`, `?type` |
| `Consumer\DTO\TranslationDomainTranslationsDTO` | `translations: array<string, TranslationValueDTO>`; `get()`, `all()` |
| `I18nLanguageCodeCountDTO` | `?languageCode`, `count` |
| `I18nStatCountDTO` | `label`, `count` |
| `ScopeKeyCoverageDTO` | `totalKeys`, `translatedByLanguage` (`list<I18nLanguageCodeCountDTO>`) |
| `DomainCoverageDTO` | `domainId`, `domainCode`, `domainName`, `totalKeys`, `translatedCount` |
| `Consumer\DTO\TranslationDomainValuesDTO` | `values`; `get()`, `all()` |

### 5.10 Enums and value object

- `Enum\I18nPolicyModeEnum`: `STRICT`, `PERMISSIVE`.
- `Enum\LockModeEnum`: `NONE`, `SHARE`, `UPDATE`; the row-lock mode of a repository locking read. Anything other than `NONE` requires an active transaction (otherwise a `LogicException` is thrown).
- `Enum\I18nErrorCodeEnum`: the string error codes of the Package exceptions ([section 6.2](#62-exception-catalog)).
- `ValueObject\LanguageCode`: `fromNullable(?string): self` (throws `InvalidLanguageCodeException`), `value(): ?string`, `isUnlocalized(): bool`, `identity(): string`, `MAX_LENGTH = 16`.
- `ValueObject\TranslationType`: `fromNullable(?string): self` (throws `I18nInvalidArgumentException`), `value(): ?string`, `MAX_LENGTH = 32`; validates only the technical token contract and preserves the exact supplied token.

### 5.11 Repository contracts, MySQL implementations and PHP-DI adapter

**Contracts (`Repository\*Interface`)** are public so a Host can compose, decorate or substitute persistence: `ScopeRepositoryInterface`, `DomainRepositoryInterface`, `DomainScopeRepositoryInterface`, `TranslationKeyRepositoryInterface`, `TranslationRepositoryInterface`, `TranslationQueryRepositoryInterface`, `DomainLanguageSummaryRepositoryInterface`, `KeyStatsRepositoryInterface`, `I18nOperationalStatsRepositoryInterface`. A successful read with no matching rows returns `null`, an empty collection or `false`, depending on the method. Writes follow the outcome contracts below. Storage failures propagate separately (see [section 6.3](#63-storage-failure-contract)).

**MySQL implementations (`Repository\Mysql\Mysql*Repository`)** are the supported implementations of those contracts: `MysqlScopeRepository`, `MysqlDomainRepository`, `MysqlDomainScopeRepository`, `MysqlTranslationKeyRepository`, `MysqlTranslationRepository`, `MysqlTranslationQueryRepository`, `MysqlDomainLanguageSummaryRepository`, `MysqlKeyStatsRepository`, `MysqlI18nOperationalStatsRepository`. Constructors: every repository takes `PDO $pdo`; `MysqlTranslationRepository` additionally takes `Maatify\SharedCommon\Contracts\ClockInterface $clock`; `MysqlTranslationKeyRepository` and `MysqlTranslationQueryRepository` accept an optional `PdoPaginator` as a second argument.

Command-repository mutation return contracts follow this matrix:

| Operation | Repository result | Contract |
|---|---|---|
| Scope/domain/key `create` | `int` | generated row ID |
| Scope/domain `updateMetadata`, `setActive`; key `updateDescription` | `bool` | true when a stored value changes, false when the row is unchanged or missing, with either PDO found-rows mode |
| Scope/domain `moveToPosition` | `bool` | true for a successful move or no-op, false only for a missing target; a non-positive id or position raises `I18nInvalidArgumentException` before any SQL; a zero-row move on an existing target, a Persistence Ordering execution failure, or a Persistence transaction-control failure from the move raises `I18nStorageException`; thrown PDO errors propagate unchanged |
| `DomainScopeRepositoryInterface::unassign` | `bool` | whether the exact mapping row was deleted |
| `TranslationRepositoryInterface::deleteByLanguageAndKey` | `bool` | whether the exact translation row was deleted |

The changed-row result reflects the stored value after MySQL applies the session's SQL mode. The corresponding Services establish existence with a locking read in the write transaction. A missing row at that read raises the corresponding not-found exception. A successful write that leaves an existing row unchanged completes as a no-op, including after conversion or truncation.

When text input may be converted or truncated, the repository compares the values under a row lock around its UPDATE. It joins an active transaction, including one started by the Service inside the operation, or owns the transaction when invoked directly without one. A thrown PDO error propagates unchanged. A non-throwing BEGIN or COMMIT failure reported by the repository's transaction runner is retained as the cause of `I18nStorageException`.

`GuardedLanguageRekeyRepositoryInterface` is the optional repository contract for an atomic destination check. Implement it only when `rekeyLanguageCode()` rejects an occupied destination while preventing concurrent writes from bypassing that check. The MySQL repository implements it. The write service keeps the destination preflight for existing implementations of `TranslationRepositoryInterface`.

`SerializedDomainLanguageSummaryRepositoryInterface` is the optional coordination contract. The built-in MySQL implementation acquires the summary write lock before authoritative changes, including when a first translation creates the summary row. Existing custom repositories can keep their existing interface and own their concurrency strategy.

Domain-specific operations retain their distinct contracts: `changeCode` and key `rename` perform guarded identity changes; translation `upsert` returns its upsert-result DTO; `rekeyLanguageCode` returns the number of migrated translations; `DomainScopeRepositoryInterface::assign` reports duplicate identity by exception and exposes no generated mapping ID; derived summary and key-stat mutations maintain package-owned derived state and expose no row IDs. These operations do not become generic create/update/delete commands.

**Optional PHP-DI adapter (`Adapter\PhpDi\I18nBindings`)**: `I18nBindings::createBuilder(): DI\ContainerBuilder` returns a builder with I18n bindings. It throws `PhpDiUnavailableException` before construction if the Host has not installed `php-di/php-di` or `psr/container`. The supported versions are `php-di/php-di` `^7.1` and `psr/container` `^1.1 || ^2.0`. Composer does not enforce them, because both packages are optional. `I18nBindings::register(DI\ContainerBuilder $builder): void` adds the same bindings to an existing Host builder. Both wire `TransactionRunnerInterface`, the core repository contracts, and the optional preview service with its storage binding. Supply `PDO` and `ClockInterface` before building the container. Services are autowired. Hosts can replace repository bindings or wire the Core directly without either optional dependency.

### 5.12 Not public API

Not supported as consumer contract, even though visible: `Repository\Mysql\PdoGateway`, `Repository\Mysql\Row`, `Repository\Mysql\MysqlGovernanceTableSupport`, `Exception\I18nErrorPolicy` (infrastructure of the exception hierarchy), the SQL text and query shapes of the repositories, `tests/`, `examples/`, `consumer-verification/`, `scripts/`, `docker/`, and any `@internal` or undocumented member. Visible in the repository does not mean supported.

### 5.13 Management — Translation Key Preview

To enable preview management, apply the [optional preview schema](schema/translation-key-preview.sql) separately on a fresh or existing installation. Pass the Host PDO to the supported `MysqlTranslationKeyPreviewRepository` and inject the repository and clock into `Management\Service\TranslationKeyPreviewService`. The service also accepts a PDO as its first argument for RC.2 compatibility. Call `activate($targets, $expiresAt)` to create a preview, `getActive($id)` to read its current state, and `deactivate($id)` to stop it. A missing, expired, or stopped preview returns `null` from `getActive()`.

The Host authorizes these operations and controls which requests can use a preview. See [Optional Translation Key Preview](#81-optional-translation-key-preview) for the storage, expiry, and rendering contracts.

## 6. Behavioral Contracts

### 6.1 Read versus write semantics

| | Writes | Reads |
|---|---|---|
| Strategy | **Fail-hard** | **Fail-soft** (runtime reads) |
| Data problems | typed `I18nExceptionInterface` exceptions | `null`, `''` as a real value, or an empty DTO |
| Governance | key creation and renames validate the target using `I18nGovernancePolicyService` | a policy denial yields an empty domain result. Single-key reads look up stored translations directly |
| Management reads | n/a | a requested identity that does not exist throws a `*NotFoundException`; lists do not check that the parent scope or domain has a record |

### 6.2 Exception catalog

Every exception defined by the Package implements `Maatify\I18n\Exception\I18nExceptionInterface` (extends `Throwable`) and extends a `maatify/exceptions` base. Concrete exceptions extend that base through an abstract I18n category class and carry a stable `I18nErrorCodeEnum` code. The exception is `I18nInvalidArgumentException`: it extends the `maatify/exceptions` validation class directly and carries its generic `INVALID_ARGUMENT` code (`n/a` in the table). Thrown `PDOException` values propagate unchanged. The handling of Persistence Ordering execution and move settlement failures, and the transaction runner's `TransactionExecutionException`, is defined in [§6.3](#63-storage-failure-contract).

| Exception | Category | Error code | Raised by |
|---|---|---|---|
| `ScopeNotAllowedException` | business rule | `SCOPE_NOT_ALLOWED` | governance policy |
| `DomainNotAllowedException` | business rule | `DOMAIN_NOT_ALLOWED` | governance policy |
| `DomainScopeViolationException` | business rule | `DOMAIN_SCOPE_VIOLATION` | governance policy |
| `InvalidLanguageCodeException` | business rule | `LANGUAGE_CODE_INVALID` | `LanguageCode`, `UpsertTranslationCommand`, `deleteTranslation`, `rekeyLanguageCode` |
| `I18nInvalidArgumentException` | validation | n/a | commands, criteria, non-positive raw IDs accepted by services, scope/domain `moveToPosition` for a non-positive id or position (before any SQL, in the services and the MySQL repositories), `changeCode`, `domainCoverage` |
| `TranslationKeyAlreadyExistsException` | conflict | `TRANSLATION_KEY_ALREADY_EXISTS` | `createKey`, `renameKey` |
| `LanguageCodeAlreadyInUseException` | conflict | `LANGUAGE_CODE_ALREADY_IN_USE` | `rekeyLanguageCode` |
| `ScopeAlreadyExistsException` / `DomainAlreadyExistsException` | conflict | `SCOPE_ALREADY_EXISTS` / `DOMAIN_ALREADY_EXISTS` | `create`, `changeCode` |
| `ScopeInUseException` / `DomainInUseException` | conflict | `SCOPE_IN_USE` / `DOMAIN_IN_USE` | `changeCode` |
| `DomainScopeAlreadyAssignedException` | conflict | `DOMAIN_SCOPE_ALREADY_ASSIGNED` | `assign` |
| `TranslationKeyNotFoundException` | not found | `TRANSLATION_KEY_NOT_FOUND` | key and translation writes, `getKey` |
| `ScopeNotFoundException` / `DomainNotFoundException` | not found | `SCOPE_NOT_FOUND` / `DOMAIN_NOT_FOUND` | scope and domain management and management reads, `assign`, `unassign` |
| `DomainScopeNotAssignedException` | not found | `DOMAIN_SCOPE_NOT_ASSIGNED` | `unassign` |
| `TranslationKeyCreateFailedException` | system | `TRANSLATION_KEY_CREATE_FAILED` | `createKey` (repository returned no identity) |
| `TranslationUpsertFailedException` | system | `TRANSLATION_UPSERT_FAILED` | `upsertTranslation` (repository returned no identity) |
| `I18nStorageException` | system | `STORAGE_FAILURE` | repositories, see [6.3](#63-storage-failure-contract) |
| `PhpDiUnavailableException` | system | `PHP_DI_UNAVAILABLE` | selecting the optional PHP-DI adapter when a prerequisite is unavailable |
| `TranslationUpdateFailedException`, `TranslationWriteFailedException` | system | `TRANSLATION_UPDATE_FAILED`, `TRANSLATION_WRITE_FAILED` | declared; the current services do not raise them |

Category base classes, catchable to handle a whole category: `I18nBusinessRuleException`, `I18nConflictException`, `I18nNotFoundException`, `I18nSystemException` (all abstract and implementing the marker).

Key creation and rename let the repository enforce current uniqueness at the write. Under an older Host snapshot, they can still use a name that another transaction has released.

Duplicate races end in the Package exception, never a raw PDO error: the database `UNIQUE` constraint is the final authority and a MySQL duplicate-key violation (driver code 1062 only) is classified into the matching conflict exception; any other failure propagates unchanged.

### 6.3 Storage failure contract

`PDO::ERRMODE_EXCEPTION` is the supported mode. A thrown `PDOException` propagates unchanged. A non-throwing failure state reported by the I18n PDO gateway becomes `I18nStorageException`. On scope and domain Ordering reads and moves, I18n wraps `OrderingExecutionException` as `I18nStorageException` and preserves the original cause. I18n also wraps a `TransactionExecutionException` from the raw Persistence `moveWithinScope()` call as `I18nStorageException` with the original cause. It performs the current read that distinguishes zero-row movement from a missing target only when the move returns a settled `false`. A move that reports zero changed rows raises `I18nStorageException` when the target row still exists. Transaction runners keep their own begin and commit failure contract: the runner injected into a Service, and the `PdoTransactionRunner` around scope and domain moves, raise `Maatify\PhpPersistence\Transaction\Exception\TransactionExecutionException` unchanged when `PdoTransactionRunner` reports a non-throwing BEGIN or COMMIT failure. When a repository compares converted or truncated text under its own runner, it retains that failure as the cause of `I18nStorageException` instead (see [section 5.11](#511-repository-contracts-mysql-implementations-and-php-di-adapter)). A database integer outside the PHP integer range raises `I18nStorageException` before it can be used as a hydrated value or generated identifier. Storage failures propagate to the caller and retain their separate meaning from a miss, an empty list or a governance denial.

## 7. Transactions and Concurrency

- **Transaction runner at the service layer:** translation writes, scope and domain mutations other than `moveToPosition()`, scope–domain assignment mutations, and `I18nStatsRebuilder::fullRebuild()` run through `maatify/php-persistence`'s `TransactionRunnerInterface` (`PdoTransactionRunner` is the supported implementation).
- **Runner-backed operations without an outer transaction:** the runner owns `BEGIN` / `COMMIT` / `ROLLBACK`.
- **Session `completion_type`:** on a connection that is exactly `PDO` or `Pdo\Mysql`, a transaction owned by the runner, a move or a preview activation ends without chaining a new transaction or releasing the session, whatever `completion_type` the Host set. I18n does not change that setting. A `PDO` subclass keeps its own `commit()` and `rollBack()`, so the setting still applies: use `completion_type = NO_CHAIN` on such a connection. The Host always ends its own outer transaction.
- **Outer transaction supported:** when the connection already has an active transaction, I18n participates and never commits or rolls back the caller's transaction; the original `Throwable` is preserved. Atomic composition with Host data requires the **same `PDO` connection**.
- **Translation key preview:** MySQL activation validates its generated ID within an owned transaction or an operation-local savepoint. An activation failure rolls back its insert within that boundary. The Host owns any outer transaction. See [section 8.1](#81-optional-translation-key-preview).
- **Translation key placement:** upserts and deletes lock the current key row for sharing before changing a translation. Its placement stays stable through the summary refresh, including when the Host already has a repeatable-read snapshot.
- **Summary writes:** the built-in services take one shared coordination point for key creation and moves, translation writes and re-keying, and whole-summary rebuilds. An exclusive InnoDB row lock on the reserved slot is acquired before authoritative changes and held until commit or rollback. This keeps summaries consistent when a key and the first translation are written concurrently, including under `READ COMMITTED`. Readers take no summary lock. Custom write paths that keep derived summaries must coordinate the same mutations before the first authoritative write.
- **Derived layers** are written in the same transaction as the authoritative change.
- **Translation mutations:** the built-in repository uses bounded InnoDB write locks for the affected exact language codes. It reserves slot 0 for summary coordination, 1 and 2 for governance ordering, and uses slots 3 through 255 for language writes. A re-key locks both codes in slot order, including the destination when it is empty. Locks last until the active transaction ends. A translation upsert checks the current exact row under the same lock and counts an insert only when it creates a row, independent of PDO affected-row mode. Writes that bypass the repository must preserve these invariants themselves.
- **Locks:** a mutation that creates usage of a scope or domain (create key, move key, assign) takes SHARE locks on the governance rows in the fixed order scope, domain, mapping. A code change takes the UPDATE lock on its row and checks usage with locking reads before changing the code. "Unused, then usage created, then code changed" therefore cannot orphan a key. Repository locking reads require an active transaction.
- **Ordering:** scope and domain creates and moves acquire their table’s reserved InnoDB lock before delegating ordering to Persistence. The reservation is independent of the presence of entity rows and serializes first creates under REPEATABLE READ and READ COMMITTED. When move settlement is unconfirmed, I18n reports the error before another Ordering read. The Host resolves the state of its transaction and connection before deciding whether to reuse either.
- **`moveToPosition()`** for scopes and domains uses `PdoTransactionRunner` inside `MysqlGovernanceTableSupport`. The runner wraps the reorder performed by `ScopedOrderingManager` and the follow-up locking read when the reorder reports failure.
- **Reads** do not open transactions and take no locks.

## 8. Persistence and Schema

- **Authority:** [schema/schema.i18n.sql](schema/schema.i18n.sql) is the fresh-install schema authority: eight tables, an `id` primary key on each, column comments and documented policies. A Host copy of it is a projection, never a second design source.
- **Fresh installation:** apply the file to a fresh database, for example with `PDO::exec` over its contents. **It begins with `DROP TABLE IF EXISTS` for all eight tables**, so applying it to a database that already holds I18n data destroys that data.
- **Translation type column:** `VARCHAR(32) NULL COLLATE utf8mb4_bin`, protected by a check constraint, with no index. It is not part of translation identity, uniqueness or generated language identity.
- **Engine:** MySQL 8.0.17 or later with InnoDB, `utf8mb4`, generated stored columns, `CHECK` constraints and `COLLATE utf8mb4_0900_bin` on language codes. That collation sets the minimum version. MySQL 8.4 is the version exercised by the Package verification.
- **Governance flags:** Scope and domain activity accepts only the stored values 0 and 1. Invalid stored flags raise `I18nStorageException` during hydration.
- **Existing installations:** use the [RC.3 schema upgrade](docs/guides/USAGE_GUIDE.md#rc3-schema-upgrade).
- **Tables:** `maa_i18n_scopes`, `maa_i18n_domains`, `maa_i18n_domain_scopes`, `maa_i18n_keys`, `maa_i18n_translations`, `maa_i18n_domain_language_summary` (derived), `maa_i18n_key_stats` (derived), and `maa_i18n_language_write_locks` (internal).
- **Host independence:** no foreign key to, and no join with, any Host table. Scope and domain codes are referenced by code, not by foreign key; the Package serializes code change versus new usage with row locks instead.
- **No soft delete.** Translations hard-delete; per-key stats cascade from their key.
- **Derived tables** are non-authoritative and rebuildable; `I18nStatsRebuilder::fullRebuild()` is the canonical recovery from drift.
- **Time:** the Package never changes the global timezone; the translation repository takes its clock from the shared `ClockInterface`; the Host owns timezone policy.

### 8.1 Optional Translation Key Preview

[The additive schema](schema/translation-key-preview.sql) installs `maa_i18n_translation_key_previews` independently of the eight core tables. It is safe to apply on an existing installation. It has no dependency on Host tables or translation records. Install it separately wherever the preview API is used.

| API | Contract |
|---|---|
| `ValueObject\PreviewTarget(scope, domain, key?)` | A null key selects the entire domain. A supplied key selects one exact identity. Components follow the core storage size limits and use case-sensitive, byte-exact matching over render inputs. Targets can include keys with no translation row. |
| `TranslationKeyPreviewService::activate(targets, expiresAt)` | Persists a non-empty list of targets and returns a snapshot with a validated ID. A failed activation rolls back its insert. Targets combine with OR. The deadline must be in the future and is stored in UTC with microsecond precision. |
| `getActive(id)` | Returns a request snapshot or null for missing, deactivated, or expired IDs. The deadline is exclusive. |
| `deactivate(id)` | Deletes the stored row and reports whether it existed. |
| `purgeExpired()` | Deletes expired rows and returns the count. Expiry takes effect on read even without cleanup. |
| `DTO\TranslationKeyPreviewDTO::matches(scope, domain, key)` | Reports whether the render identity matches any selected target. |
| `TranslationKeyPreviewDTO::labelFor(scope, domain, key)` | Returns `scope.domain.key` on a match and null otherwise. The label is for display. Keep the three components separate when matching. |
| `TranslationKeyPreviewDTO::applyToDomain(scope, domain, messages)` | Replaces matching values without mutating the source map or introducing new entries. |

Construct `TranslationKeyPreviewService` with a `TranslationKeyPreviewRepositoryInterface` and a clock. `MysqlTranslationKeyPreviewRepository(PDO)` is the supported built-in implementation. Its `insert()` stores the supplied deadline as the same instant in UTC and returns it in UTC. The service also accepts a PDO as its first argument for RC.2 compatibility. Preview reads and writes use the supplied connection and honor its transaction boundaries. Preview changes affect new snapshots once visible to the reading connection. The Host supplies the clock and applies the feature only in authorized presentation paths. The existing Consumer and Management read APIs keep their normal behavior. See the [usage guide](docs/guides/USAGE_GUIDE.md#12-translation-key-preview) for PHP and JavaScript wiring.

## 9. Consumer Workflow

```text
Host input -> Public API -> Domain service -> Integration boundary -> Observable result
```

| Step | Example |
|---|---|
| Host input | scope `web`, domain `home`, key `title`, language code `ar`, value `...` |
| Public API | `CreateScopeCommand`, `CreateDomainCommand`, `assign`, `CreateKeyCommand`, `UpsertTranslationCommand` through the management and write services |
| Domain service | key creation and renames validate the target policy before writing. Writes that change derived state update it in the same transaction |
| Integration boundary | your `PDO` (MySQL) through the Package repositories |
| Observable result | `getValue('ar', 'web', 'home', 'title')` returns the value; `null` for an exact miss; management and operational reads show keys, grids and counts |

The runnable form of this workflow is [examples/01-core-wiring-and-first-translation.php](examples/01-core-wiring-and-first-translation.php); the external-consumer proof is [consumer-verification/](consumer-verification/).

## 10. Verification Evidence

| Evidence | Where |
|---|---|
| Unit and Real MySQL Integration suites | `tests/`, run by `composer test` |
| External-consumer proof (separate Composer root, production autoload, real MySQL, two clean runs) | `consumer-verification/`, run by `composer verify:consumer` |
| Smoke-executed examples | `examples/`, run by `composer check:examples` |
| Package CI | `.github/workflows/ci-i18n-package.yml` in this standalone repository |

The local command behind every CI gate is listed in [README.md](README.md#development-and-testing).

## 11. Host-Owned Responsibilities

The Host owns, and I18n never does:

- the language registry and everything about a language except its exact code;
- resolving any Host identity (for example a language ID in a route) to an exact code **before** calling I18n; IDs never cross the I18n boundary;
- locale selection and any fallback chain;
- semantic validation of language codes (I18n stores any technically valid code, including an unknown one; a code with no Host language is an orphan by Host policy, not an I18n error);
- renaming a language code atomically: call `TranslationWriteService::rekeyLanguageCode()` in the same transaction, on the same connection, as the Host's own rename; renaming the code in the Host alone leaves I18n rows under the old code;
- composing language names, icons and activity with the exact-code counts of the operational and management reads;
- caching and cache invalidation after writes;
- authorization, and the database connection and its error mode.

## 12. Related Documents

- [ARCHITECTURE.md](ARCHITECTURE.md): component boundaries.
- [BOOK/INDEX.md](BOOK/INDEX.md): conceptual and deep documentation (it never overrides this reference).
