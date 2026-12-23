# Changelog

This file records package contents by release target. The package's initial contents are allocated to `1.0.0-rc.1`.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

The current Published Release Candidate is [`1.0.0-rc.3`](https://packagist.org/packages/maatify/php-i18n#v1.0.0-rc.3), published on 2026-12-23. [`1.0.0-rc.2`](https://packagist.org/packages/maatify/php-i18n#v1.0.0-rc.2) was published on 2026-11-14. No Stable release or Stable support line exists.

## [Unreleased]

## [1.0.0-rc.3] - 2026-12-23

### Added

- `I18nBindings::createBuilder()` returns a PHP-DI builder with the I18n bindings. `PhpDiUnavailableException` and the `PHP_DI_UNAVAILABLE` error code report a missing prerequisite.
- `TranslationKeyPreviewRepositoryInterface` lets a Host inject preview storage. `TranslationKeyPreviewService` still accepts a `PDO`.
- Optional repository contracts for joined reads, guarded language re-keying and coordinated summary writes. Custom repositories can keep the RC.2 interfaces, whose methods are unchanged. See [Package Reference §5.11](I18N_PACKAGE_REFERENCE.md#511-repository-contracts-mysql-implementations-and-php-di-adapter).

### Changed

- Exclude repository-development governance files, such as agent instructions and pinned standards copies, from the distributed archives.
- Declare PHP `^8.4` as the technical requirement. Every PHP version admitted by RC.2 stays eligible. The range no longer encodes PHP security floors, so Hosts choose a patched interpreter.
- Use Stable `maatify/php-persistence:^1.1` for Ordering, Pagination and Transactions. I18n remains an RC and is the only package that needs an explicit RC allowance for a clean installation.
- **Breaking for invalid input:** scope and domain `moveToPosition()` reject a non-positive id or position with `I18nInvalidArgumentException` before storage access. RC.2 let the Persistence `InvalidOrderingOperationException` escape, so the exception type, marker interface and message change for that input. Handlers of `InvalidOrderingOperationException` or `PhpPersistenceExceptionInterface` around these calls must catch `I18nInvalidArgumentException`. Handlers of `ValidationMaatifyException` still match. Valid moves are unchanged.
- **Breaking for older servers:** the RC.3 schema needs MySQL 8.0.17 or later for the `utf8mb4_0900_bin` collation. RC.2 declared no minimum version. Upgrade an older server before applying the schema.
- Writes now lock rows in the new internal table `maa_i18n_language_write_locks`. A database user with per-table privileges needs `SELECT`, `INSERT` and `UPDATE` on it. Key and translation writes that maintain summaries run one at a time per database, and a Host-owned transaction holds the lock until it ends. Keep such transactions short. Reads take no lock.
- PHP-native cached Persistence page DTOs and sort directions require migration from RC.1 and RC.2. Clear the affected entries before switching and rebuild them with RC.3 after the switch, or decode them with the installed old version before switching and store JSON or backing strings. Page JSON and the `ASC`/`DESC` backing strings remain compatible.

### Fixed

- Give every translation grid cell a distinct sort position, so pages over unchanged data neither repeat nor skip cells. Rows that tied in RC.2 can move to another page.
- Commit successful writes in transactions that I18n owns before the call returns, even when the Host session uses `completion_type` `CHAIN` or `RELEASE`. Previously, later writes could join a chained transaction and be lost, or the server could close the session after the first commit. This applies to `PDO` and `Pdo\Mysql` connections. A `PDO` subclass still needs `NO_CHAIN`. When the Host has already opened a transaction, I18n joins it and the Host still commits or rolls back. See [Package Reference §7](I18N_PACKAGE_REFERENCE.md#7-transactions-and-concurrency).
- Keep the same language codes valid on PHP 8.6, whose default `trim()` also removes form feed.
- Report an explicit capability error when selecting the optional PHP-DI adapter without its prerequisites. Existing Host builders can still register the I18n bindings directly.
- Preserve changed-row results for scope and domain metadata or activity and key descriptions in either PDO found-rows mode. Management services accept unchanged stored values on existing rows, including text MySQL accepts but truncates.
- Propagate Ordering storage failures as `I18nStorageException` with the original Persistence cause. An unconfirmed move settlement raises a storage error before any absence check. A thrown `PDOException` retains its identity.
- Protect language re-keying from stale snapshots and concurrent translation writers.
- Preserve trailing spaces and valid RC.2 codes containing NUL and non-breaking space. Reject Unicode whitespace-only codes and codes that are empty under the RC.2 `trim()` check.
- Keep translated counts correct on unchanged upserts with PDO found-rows enabled.
- Reject stored integers and generated IDs outside the PHP integer range.
- Refresh translation coverage in the current scope and domain when a Host transaction started before the key moved.
- Keep coverage correct when the first translation and a key are created concurrently.
- Use current key uniqueness when an older Host snapshot still sees a released name.
- Read exact key identities and translations together. Built-in MySQL domain reads also apply governance in the same statement.
- Serialize initial scope and domain display order allocation.
- Roll back failed preview activations and support injected preview storage. The built-in storage keeps the deadline instant in UTC, and an invalid stored target keeps the decoding or validation error as its cause.
- Reject invalid stored activity flags and malformed language filter lists. Measure UTF-8 input lengths independently of Host encoding.
- Correct source documentation of governance errors, list filters, the active-domain list, and the legacy `onKeyDeleted` callback. Behavior is unchanged.
- Remove an undeclared use of the `ctype` extension, so the package runs on PHP builds without it.
- State the supported PHP-DI and `psr/container` versions for the optional adapter, and link the security policy in the Composer metadata.
- Correct the coverage rebuild procedure after authorized manual key deletion.

Existing RC installations need the [RC.3 dependency upgrade](docs/guides/USAGE_GUIDE.md#rc3-dependency-upgrade) and the [RC.3 schema upgrade](docs/guides/USAGE_GUIDE.md#rc3-schema-upgrade). The exact Persistence RC that RC.2 required in the root manifest conflicts with RC.3.

## [1.0.0-rc.2] - 2026-11-14

### Added

- Optional translation key previews with domain and exact-key selectors, expiry, and Host-controlled authorization and transactions.

### Changed

- Migrate ordering, pagination and transactions to the exact `maatify/php-persistence:1.0.0-rc.1` trial. Consumers of this RC must allow that RC in their root Composer manifest and update public Pagination and Transaction imports to the new namespace.
- Update GitHub organization links and clarify free proprietary licensing.
- Identify the release artifact separately from the publication state at qualification.

## [1.0.0-rc.1] - 2026-10-03

### Added

- Nullable exact translation `type` metadata with opaque consumer-defined tokens and rich single/domain consumer reads; nullable `type` is part of the fresh-install schema, and value-only reads remain available.
- Governed, structured translation keys (`scope.domain.key_part`) with scope, domain and assignment management.
- Exact-scope translation values keyed by a Host-owned, nullable `language_code`; runtime reads never fall back.
- Fail-soft runtime reads (`TranslationReadService`, `TranslationDomainReadService`) and fail-hard writes with a typed exception catalog.
- Management reads with paginated, criteria-driven lists and an operational read surface of exact-code counts and coverage.
- Synchronous derived summary and per-key counters, with a deterministic full rebuild.
- Explicit language-code re-key (`TranslationWriteService::rekeyLanguageCode`).
- Package-owned MySQL schema of seven `maa_i18n_*` tables.
- Transactions, ordering and pagination through `maatify/persistence`; joining an outer transaction on the same connection.
- Optional PHP-DI integration (`Adapter\PhpDi\I18nBindings`); the Core needs no container.
- Canonical Package Reference, Usage Guide, executable examples and AI-consumer navigation (`llms.txt`).
- Package verification: Unit and real-MySQL Integration suites, a Consumer Verification Harness, example smoke execution, and a package CI workflow.

[Unreleased]: https://github.com/Maatify-ltd/php-i18n/compare/v1.0.0-rc.3...HEAD
[1.0.0-rc.3]: https://github.com/Maatify-ltd/php-i18n/releases/tag/v1.0.0-rc.3
[1.0.0-rc.2]: https://github.com/Maatify-ltd/php-i18n/releases/tag/v1.0.0-rc.2
[1.0.0-rc.1]: https://github.com/Maatify-ltd/php-i18n/releases/tag/v1.0.0-rc.1
