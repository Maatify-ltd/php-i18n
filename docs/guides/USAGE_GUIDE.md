# I18n Usage Guide

How to integrate `maatify/php-i18n` into an application. This guide presents the contract; it does not define one. The canonical contract and the complete Public Runtime API inventory live in [I18N_PACKAGE_REFERENCE.md](../../I18N_PACKAGE_REFERENCE.md).

> Release Candidate artifact `1.0.0-rc.3` was unpublished at preparation. At preparation, Release Candidate [`1.0.0-rc.2`](https://packagist.org/packages/maatify/php-i18n#v1.0.0-rc.2) was available on Packagist. No Published Stable release or Stable support line existed at preparation.

The examples below apply to `1.0.0-rc.3`. The exact command below resolves once `1.0.0-rc.3` is published on Packagist. See [requirements](../../composer.json). Only I18n requires an RC allowance. Composer resolves the Stable Persistence dependency within `^1.1` with `minimum-stability: stable`.

```bash
composer require maatify/php-i18n:1.0.0-rc.3@RC
```

For a project that already has RC.1 or RC.2, follow the [dependency upgrade](#rc3-dependency-upgrade) and the [schema upgrade](#rc3-schema-upgrade) instead of running the command as it stands.

For the earlier releases, see the [`1.0.0-rc.2` guide](https://github.com/Maatify-ltd/php-i18n/blob/v1.0.0-rc.2/docs/guides/USAGE_GUIDE.md) or the [`1.0.0-rc.1` guide](https://github.com/Maatify-ltd/php-i18n/blob/v1.0.0-rc.1/docs/guides/USAGE_GUIDE.md).

### RC.3 dependency upgrade

RC.2 needed an exact Persistence RC in your root `composer.json`. That requirement conflicts with RC.3, and the lock file also holds the old version. Upgrade in this order:

1. Change the root requirement without resolving dependencies yet. If I18n is the only consumer of Persistence, remove it:

   ```bash
   composer remove --no-update maatify/php-persistence
   ```

   If your application calls Persistence directly, move it to the Stable range instead:

   ```bash
   composer require --no-update "maatify/php-persistence:^1.1"
   ```

2. Run the RC.3 install command above with `--with-all-dependencies` (`-W`) added, so Composer can replace the locked Persistence version.

Step 1 is about `maatify/php-persistence`, which only RC.2 used. For RC.1, start at step 2.

RC.1 used a different package, `maatify/persistence`. It does not conflict with RC.3. If your root `composer.json` requires it, keep that requirement while other code still uses the package, and remove it once nothing does. Without a root requirement, Composer removes the package when no other dependency needs it.

I18n RC.3 does not accept the old package's types, even while that package is installed. Update the types your code passes to I18n, receives from it or catches around its calls:

| RC.1 type in `Maatify\Persistence` | RC.3 type in `Maatify\PhpPersistence` |
|---|---|
| `Pdo\Transaction\PdoTransactionRunner` | `Transaction\Repository\PdoTransactionRunner` |
| `Pdo\Transaction\TransactionRunnerInterface` | `Transaction\Repository\TransactionRunnerInterface` |
| `Pdo\Pagination\PageRequest` | `Pagination\Criteria\PageRequest` |
| `Pdo\Pagination\PageResult` | `Pagination\DTO\PageResultDTO` |
| `Pdo\Pagination\PdoPaginator` | `Pagination\Repository\PdoPaginator` |
| `Pdo\Pagination\SortDirectionEnum` | `Pagination\Enum\SortDirectionEnum` |
| `Exception\TransactionExecutionException` | `Transaction\Exception\TransactionExecutionException` |
| `Exception\PaginationExecutionException` | `Pagination\Exception\PaginationExecutionException` |
| `Exception\PersistenceException` (marker interface) | `Exception\PhpPersistenceExceptionInterface` |

`PdoPaginator` matters only if you inject one into `MysqlTranslationKeyRepository` or `MysqlTranslationQueryRepository`. The exception rows apply where Persistence errors pass through I18n, such as paginated lists and the transaction runner. Scope and domain moves differ: I18n raises its own exceptions for invalid input and ordering failures there. The transaction runner around a move raises `TransactionExecutionException` only for a non-throwing `BEGIN` or `COMMIT` failure. A thrown `PDOException` propagates unchanged. See the [storage failure contract](../../I18N_PACKAGE_REFERENCE.md#63-storage-failure-contract).

Do not reuse cache entries that hold PHP-native serialized Persistence pagination results or sort-direction enums written under I18n RC.1 or RC.2. RC.1 entries contain the old package's types. If that package stays installed, PHP can still decode them, but the results are not RC.3 types. Handle these entries in one of two ways:

- **Discard them:** stop the old writers and clear the affected entries before switching to RC.3. Rebuild the cache with RC.3 after the switch. Entries rebuilt by the old installation have the old format again.
- **Keep their values:** before the switch, decode the entries with the installed old version. Store pagination results as JSON and sort directions as their backing strings.

This applies to the Persistence versions shipped with I18n RC.1 and RC.2 and to Hosts that used Persistence RC.2 directly. The Stable enum retains the `ASC` and `DESC` constants and backing strings, but uses the enum case names `Asc` and `Desc`. The page JSON contract is preserved. See the [Persistence Stable migration notes](https://github.com/Maatify-ltd/php-persistence/blob/v1.0.0/PHP_PERSISTENCE_PACKAGE_REFERENCE.md#16-rc2-sort-direction-migration).

### RC.3 schema upgrade

The upgraded schema needs MySQL 8.0.17 or later, the first version with the `utf8mb4_0900_bin` collation. The Package verification runs on MySQL 8.4. Check the server version first: on an older server the migration fails at its first `ALTER TABLE`, before it changes any stored table.

RC.3 also writes to a new internal table, `maa_i18n_language_write_locks`. If the application's database user has privileges on individual tables, grant it `SELECT`, `INSERT` and `UPDATE` on this table after the migration and before enabling RC.3. Without them, translation writes, key creation and renames, and scope and domain creation and moves fail.

For an existing RC.1 or RC.2 database, back up the I18n tables and pause traffic from the previous version. Apply [the exact-language migration](../../schema/migrations/2026-11-18-exact-language-writes.sql) to the I18n database before enabling RC.3. Run the migration outside an open transaction with a MySQL client that stops on the first error.

Before applying persistent DDL, the migration checks both translation and summary rows against the [exact language-code contract](../../I18N_PACKAGE_REFERENCE.md#4-language-code-contract) and both governance tables for active flags outside 0 or 1. If a preflight fails, resolve the affected values under Host policy before retrying. The migration preserves valid codes and translation values byte for byte, including trailing spaces and valid mixtures such as NUL followed by non-breaking space. If an old ordering contains duplicate positions, the migration assigns distinct positions in its existing `sort_order, id` display order. The DDL statements commit separately, so keep traffic paused until the whole migration succeeds. Re-running the migration after a partial DDL failure is safe.

After the migration, run `I18nStatsRebuilder::fullRebuild()` with write traffic still paused to rebuild summaries and counters from the stored translations. The rebuild uses existing authoritative rows and cannot restore values overwritten by the previous collation.

## 1. Fit, Requirements and Boundaries

**Use I18n when** you want database-driven translations in MySQL with structured keys (`scope.domain.key_part`), a governance policy for key creation, renames and domain reads, and values stored per exact language code.

**You need:**

- For the checkout used in these examples, PHP `^8.4` with `ext-pdo`, `ext-pdo_mysql` and `ext-mbstring`. This is a technical range, so run a patch release that has the current PHP security fixes. See [composer.json](../../composer.json) for the checkout requirements.
- a MySQL database and a `PDO` connection with `PDO::ERRMODE_EXCEPTION`;
- the canonical schema applied once to a fresh database: [schema/schema.i18n.sql](../../schema/schema.i18n.sql) (it starts with `DROP TABLE IF EXISTS` for the eight `maa_i18n_*` tables, so never apply it over live data);
- a clock implementing `Maatify\SharedCommon\Contracts\ClockInterface` (for example `SystemClock`).

**I18n does not:** own languages or locale selection, fall back to another language, cache, load files, delete keys, or ship a migration framework. ([Reference section 11](../../I18N_PACKAGE_REFERENCE.md#11-host-owned-responsibilities))

**Primary calls:**

| You want to | Call |
|---|---|
| read one value | `TranslationReadService::getValue()` |
| read one value with its optional type | `TranslationReadService::getTranslation()` |
| read a whole domain | `TranslationDomainReadService::getDomainValues()` |
| read a whole domain with each row's optional type | `TranslationDomainReadService::getDomainTranslations()` |
| define scopes, domains, assignments | the three governance management services |
| create keys, write values | `TranslationWriteService` |
| build an admin screen | `I18nManagementReadService` |
| show coverage numbers | `I18nOperationalReadService` |
| preview translation keys | `TranslationKeyPreviewService` with the optional schema |
| rename a language code | `TranslationWriteService::rekeyLanguageCode()` |

## 2. Capability Map

| Capability | Walkthrough | Example |
|---|---|---|
| Wire the Core without a container | [3](#3-wire-the-core) | [01](../../examples/01-core-wiring-and-first-translation.php) |
| Govern scopes and domains | [4](#4-govern-scopes-and-domains) | [02](../../examples/02-governance-management.php) |
| Create keys and write translations | [5](#5-create-keys-and-write-translations) | [01](../../examples/01-core-wiring-and-first-translation.php) |
| Exact runtime reads and Host-owned fallback | [6](#6-read-translations) | [03](../../examples/03-exact-reads-and-host-fallback.php) |
| Management reads and pagination | [7](#7-management-reads) | [04](../../examples/04-management-reads-and-operational-facts.php) |
| Operational facts and derived-state repair | [8](#8-operational-facts-and-derived-state-repair) | [04](../../examples/04-management-reads-and-operational-facts.php) |
| Transactions and language-code re-key | [9](#9-transactions-and-language-code-changes) | [05](../../examples/05-language-code-rekey-and-transactions.php) |
| Translation key preview | [12](#12-translation-key-preview) | [07](../../examples/07-translation-key-preview.php) |
| Optional PHP-DI integration | [10](#10-optional-php-di-integration) | [06](../../examples/06-optional-php-di.php) |

The examples run against a disposable MySQL (`composer check:examples`) and are smoke-executed in CI, so they are kept true.

## 3. Wire the Core

**Input:** a `PDO`, a clock. **Public call:** construct repositories, then services. **Result:** ready-to-use services. **Boundary:** the connection is yours; use the same `PDO` everywhere you want atomicity.

```php
use Maatify\I18n\Consumer\Service\TranslationDomainReadService;
use Maatify\I18n\Consumer\Service\TranslationReadService;
use Maatify\I18n\Enum\I18nPolicyModeEnum;
use Maatify\I18n\Management\Service\TranslationWriteService;
use Maatify\I18n\Repository\Mysql\MysqlDomainLanguageSummaryRepository;
use Maatify\I18n\Repository\Mysql\MysqlDomainRepository;
use Maatify\I18n\Repository\Mysql\MysqlDomainScopeRepository;
use Maatify\I18n\Repository\Mysql\MysqlKeyStatsRepository;
use Maatify\I18n\Repository\Mysql\MysqlScopeRepository;
use Maatify\I18n\Repository\Mysql\MysqlTranslationKeyRepository;
use Maatify\I18n\Repository\Mysql\MysqlTranslationRepository;
use Maatify\I18n\Service\I18nGovernancePolicyService;
use Maatify\I18n\Service\MissingCounterService;
use Maatify\PhpPersistence\Transaction\Repository\PdoTransactionRunner;
use Maatify\SharedCommon\Infrastructure\SystemClock;

$pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$clock = new SystemClock(new DateTimeZone('UTC'));

$scopeRepository = new MysqlScopeRepository($pdo);
$domainRepository = new MysqlDomainRepository($pdo);
$domainScopeRepository = new MysqlDomainScopeRepository($pdo);
$keyRepository = new MysqlTranslationKeyRepository($pdo);
$translationRepository = new MysqlTranslationRepository($pdo, $clock);
$transactions = new PdoTransactionRunner($pdo);          // same connection

$policy = new I18nGovernancePolicyService($scopeRepository, $domainRepository, $domainScopeRepository, I18nPolicyModeEnum::STRICT);
$counter = new MissingCounterService(
    new MysqlDomainLanguageSummaryRepository($pdo),
    $keyRepository,
    new MysqlKeyStatsRepository($pdo),
);

$writer = new TranslationWriteService($transactions, $keyRepository, $translationRepository, $policy, $counter);
$reader = new TranslationReadService($keyRepository, $translationRepository);
$domainReader = new TranslationDomainReadService($keyRepository, $translationRepository, $policy);
```

`STRICT` is the production policy mode. The complete wiring, including the governance and management services, is in [example 01](../../examples/01-core-wiring-and-first-translation.php). No container is required.

## 4. Govern Scopes and Domains

**Input:** `CreateScopeCommand`, `CreateDomainCommand`, codes. **Public call:** `I18nScopeManagementService`, `I18nDomainManagementService`, `I18nScopeDomainManagementService`. **Result:** ids and persisted governance state. **Boundary:** each call is one I18n transaction, or joins yours.

```php
$scopes->create(new CreateScopeCommand('web', 'Website'));
$domains->create(new CreateDomainCommand('home', 'Home page'));
$assignments->assign('web', 'home');          // STRICT allows key creation in (web, home)
```

Also available: `updateMetadata`, `setActive`, `moveToPosition` (display order is appended on create and only changed through this call) and `changeCode`, which succeeds only while the code is unused (`ScopeInUseException` / `DomainInUseException` otherwise). An inactive scope or domain prevents key creation and renames targeting that pair. See [governance modes](../../I18N_PACKAGE_REFERENCE.md#56-governance-policy-and-derived-state-services) for the rules.

## 5. Create Keys and Write Translations

**Input:** `CreateKeyCommand`, `UpsertTranslationCommand`. **Public call:** `TranslationWriteService`. **Result:** key id, translation id. **Boundary:** key creation and renames validate the target against the policy. Changes to derived summaries occur in the same transaction as the corresponding write.

```php
$keyId = $writer->createKey(new CreateKeyCommand('web', 'home', 'title', 'Home page title'));

$writer->upsertTranslation(new UpsertTranslationCommand(languageCode: 'en', keyId: $keyId, value: 'Welcome', type: null));
$writer->upsertTranslation(new UpsertTranslationCommand(languageCode: 'ar', keyId: $keyId, value: 'مرحبا', type: null));
$writer->upsertTranslation(new UpsertTranslationCommand(languageCode: null, keyId: $keyId, value: 'Neutral', type: null));  // unlocalized scope
$writer->upsertTranslation(new UpsertTranslationCommand(languageCode: 'fr', keyId: $keyId, value: '', type: null));         // authoritative empty value

$richKeyId = $writer->createKey(new CreateKeyCommand('web', 'home', 'rich-copy'));
$writer->upsertTranslation(new UpsertTranslationCommand(
    languageCode: 'en',
    keyId: $richKeyId,
    value: '<p>Formatted copy</p>',
    type: 'client.rich-copy', // Example token defined by this consumer; I18n assigns it no behavior.
));
```

Every write supplies `type` explicitly. Use `null` when the consumer declares no type, or pass any valid consumer-defined token. `client.rich-copy` is only this example consumer's choice; the Package accepts valid tokens without a built-in vocabulary and stores the value and token as-is. It does not render or sanitize the value.

`renameKey` renames and/or moves a key and keeps its id and translations; `updateKeyDescription` changes the description; `deleteTranslation` removes one exact row. There is no key deletion. Failures are typed: `TranslationKeyAlreadyExistsException`, `ScopeNotAllowedException`, `DomainNotAllowedException`, `DomainScopeViolationException`, `TranslationKeyNotFoundException`, `InvalidLanguageCodeException` (full catalog: [Reference 6.2](../../I18N_PACKAGE_REFERENCE.md#62-exception-catalog)).

## 6. Read Translations

**Input:** exact language code (or `null`), scope, domain, key. **Public call:** `getValue` / `getTranslation` and `getDomainValues` / `getDomainTranslations`. **Result:** the exact string or value-only DTO, or a rich DTO containing both value and type. **Boundary:** invalid codes and misses are fail-soft, reads never fall back, and storage failures propagate.

```php
$reader->getValue('ar', 'web', 'home', 'title');          // 'مرحبا'
$reader->getValue('de', 'web', 'home', 'title');          // null: 'de' owns no row, nothing falls back
$reader->getValue('fr', 'web', 'home', 'title');          // '' : an empty value is a real value
$reader->getValue(null, 'web', 'home', 'title');          // 'Neutral': the unlocalized scope only
$reader->getValue('   ', 'web', 'home', 'title');         // null: an invalid code reads as a miss
$reader->getTranslation('en', 'web', 'home', 'rich-copy'); // TranslationValueDTO: value + 'client.rich-copy'

$domainReader->getDomainValues('ar', 'web', 'home')->all();   // ['title' => 'مرحبا']
$domainReader->getDomainTranslations('en', 'web', 'home')->get('rich-copy'); // value + type
```

The value-only methods keep their existing result shapes. Rich reads distinguish a missing row (`null` from the single read or an absent domain key) from an existing row whose type is `null`. An empty value remains present. Every non-null token is opaque and consumer-defined; I18n gives it no special meaning. Escaping and sanitization for the output context remain consumer responsibilities.

Language codes are case-sensitive. A request for `'ar-EG'` reads that code exactly.

Deactivating a scope or domain keeps its existing keys and values. A domain read returns an empty result once it sees the inactive scope or domain. A single-key read can still return the stored value for the requested language. [Example 03](../../examples/03-exact-reads-and-host-fallback.php) runs both reads after deactivating the domain.

**Fallback is yours.** If your product wants `ar-EG` then `ar` then `en`, write that chain around `getValue` (see [example 03](../../examples/03-exact-reads-and-host-fallback.php)). An empty string is an existing translation.

With the built-in MySQL repositories on one PDO connection, `getDomainValues` and `getDomainTranslations` apply governance and read translations in one SQL statement. See the [read contract](../../I18N_PACKAGE_REFERENCE.md#51-consumer-reads-consumer) for isolation and custom repository behavior. If the Host caches a domain result, invalidate it after writes.

## 7. Management Reads

**Input:** `*Criteria` objects carrying a `PageRequest`; you supply the exact language codes to measure. **Public call:** `I18nManagementReadService`. **Result:** `PageResultDTO` of DTOs. **Boundary:** I18n never reads your language table.

```php
$page = $managementRead->searchKeys(new KeyListCriteria(
    'web',
    page: new PageRequest(page: 1, perPage: 20, sortBy: 'key_part', sortDirection: 'asc'),
));

$grid = $managementRead->pageDomainTranslationGrid(new DomainTranslationGridCriteria('web', 'home', ['ar', 'fr']));
// every key x every supplied code; existing rows include type, missing rows have null ID/value/type
```

Details of identities (`getScope`, `getDomain`, `getKey` throw `*NotFoundException`), the available lists and their allowed sort keys are in [Reference 5.4](../../I18N_PACKAGE_REFERENCE.md#54-management-reads-managementservice).

## 8. Operational Facts and Derived-State Repair

**Input:** a scope code and an exact language code. **Public call:** `I18nOperationalReadService`. **Result:** counts and coverage DTOs by exact code. **Boundary:** you compose names, order and "languages with zero translations".

```php
$total = $operationalRead->totalKeyCount();
$translated = $operationalRead->translatedCountByLanguageCode();   // no entry means zero for that code
$coverage = $operationalRead->domainCoverage('web', 'ar');
```

The derived summary tables are rebuildable from keys and translations. After a manual database edit or a bad import, `I18nStatsRebuilder::fullRebuild()` repairs them in one transaction.

## 9. Transactions and Language-Code Changes

**Input:** the old and the new code. **Public call:** `rekeyLanguageCode`. **Result:** the number of re-keyed translations. **Boundary:** open your own transaction on the same connection; I18n joins it and never commits or rolls it back.

```php
$pdo->beginTransaction();
// 1. rename the code in YOUR language registry (your SQL)
$rekeyed = $writer->rekeyLanguageCode('ar', 'ar-EG');
$pdo->commit();   // or $pdo->rollBack(): both sides roll back together
```

`rekeyLanguageCode` refuses with `LanguageCodeAlreadyInUseException` when the target code already owns translations (nothing is merged). The same joining rule applies to every I18n write: wrap several I18n calls and your own writes in one transaction to make them atomic ([Reference section 7](../../I18N_PACKAGE_REFERENCE.md#7-transactions-and-concurrency)).

## 10. Optional PHP-DI Integration

**Input:** your `PDO` and clock definitions. **Public call:** `I18nBindings::createBuilder()`, or `I18nBindings::register($builder)` on your own builder. **Result:** `createBuilder()` returns a `ContainerBuilder` with the I18n bindings; `register()` adds them to your builder and returns nothing. **Boundary:** the Host installs PHP-DI, adds its definitions and calls `build()` to get the container.

**Prerequisite:** `composer require php-di/php-di:^7.1` in your application (it brings `psr/container`). The Core never needs it.

`I18nBindings::createBuilder()` selects the adapter and registers the bindings. If either prerequisite is absent, it throws `PhpDiUnavailableException` with error code `PHP_DI_UNAVAILABLE` before constructing a builder. Hosts with an existing PHP-DI builder can pass it to `I18nBindings::register($builder)`.

```php
$builder = Maatify\I18n\Adapter\PhpDi\I18nBindings::createBuilder();
$builder->addDefinitions([
    PDO::class => $pdo,
    Maatify\SharedCommon\Contracts\ClockInterface::class => $clock,
]);
$container = $builder->build();

$writer = $container->get(Maatify\I18n\Management\Service\TranslationWriteService::class);   // autowired
```

## 11. Troubleshooting

| Symptom | Check |
|---|---|
| a single-key read returns `null` | check the structured key and exact stored language code, including `null` for the unlocalized scope |
| a domain read is empty | check for stored values in the exact language scope and verify the pair against the [configured governance mode](../../I18N_PACKAGE_REFERENCE.md#56-governance-policy-and-derived-state-services) |
| a key cannot be created | check the typed error. Under `STRICT`, verify the scope and domain both exist, are active and have an assignment |
| a code change is refused | the scope or domain code is still used by an assignment or a key |
| a changed value does not show | I18n does not cache; invalidate your own cache after writes |
| counts look wrong after a manual database edit | run `I18nStatsRebuilder::fullRebuild()` |
| `LogicException` about a locking read | a repository locking read needs an active transaction; use the services, which open one |

## 12. Translation Key Preview

**Input:** `PreviewTarget` objects with a future deadline, then the preview ID. **Public call:** `activate()`, `getActive()` and `deactivate()` on `TranslationKeyPreviewService`. **Result:** `activate()` returns a `TranslationKeyPreviewDTO`; `getActive()` returns one, or `null` for a missing, stopped or expired preview; `deactivate()` returns whether the preview existed. **Boundary:** nothing is replaced automatically. The Host authorizes the preview, calls `labelFor()` or `applyToDomain()` on the DTO, and bypasses shared caches. A DTO already loaded does not change when the preview stops or expires.

Install the optional [preview schema](../../schema/translation-key-preview.sql) once on a fresh or existing installation. It adds one table without changing translation data. Create the built-in `MysqlTranslationKeyPreviewRepository` with your I18n PDO, then pass the repository and clock to `TranslationKeyPreviewService`. The same PDO lets Host-owned transactions include preview writes. The service also accepts a PDO as its first argument for RC.2 compatibility.

```php
use Maatify\I18n\ValueObject\PreviewTarget;
use Maatify\I18n\Management\Service\TranslationKeyPreviewService;
use Maatify\I18n\Repository\Mysql\MysqlTranslationKeyPreviewRepository;

$previewRepository = new MysqlTranslationKeyPreviewRepository($pdo);
$previews = new TranslationKeyPreviewService($previewRepository, $clock);

// In the authorized management action:
$created = $previews->activate([
    new PreviewTarget('web', 'checkout'),
    new PreviewTarget('web', 'account', 'profile.save'),
], $clock->now()->modify('+10 minutes'));

// At the start of a request, after the Host authorizes the selected preview:
$preview = $authorizedPreviewId === null ? null : $previews->getActive($authorizedPreviewId);

// When rendering an individual key (including a translation miss):
$text = $preview?->labelFor($scope, $domain, $key) ?? $normalText;

// When serializing already cached translation values for JavaScript:
$frontendMessages = $preview?->applyToDomain($scope, $domain, $cachedDomainMessages)
    ?? $cachedDomainMessages;
```

Match against the structured scope, domain, and key supplied by the renderer. For a frontend that uses a flat message map, apply the preview to each domain map before flattening, in the same merge order as normal rendering. The map operation preserves existing entries. For known keys with no translation, use `labelFor()` with the structured key and export the resulting label if selected. Escape labels using the same output rules as translated values.

The Host controls who can activate a preview, who can see it, and how an authorized request selects a preview ID. An ID is not a credential. The Host can select one preview per authorized session or select one for the whole site, for example on a staging environment. For preview requests, bypass cache reads and writes at both the shared page cache and CDN. Reads must be bypassed before a cache can serve a normal page, and writes must be bypassed so preview output stays private. Keep the cached translation values intact.

Call `deactivate($id)` to stop a preview. Resolve `getActive($id)` again on the next request so deactivation and expiry take effect. If the Host needs to reclaim storage, call `purgeExpired()` periodically.

## 13. Where Next

[I18N_PACKAGE_REFERENCE.md](../../I18N_PACKAGE_REFERENCE.md) for every contract, [examples/](../../examples/) for runnable code, [BOOK/INDEX.md](../../BOOK/INDEX.md) for the concepts behind the design, and [README.md](../../README.md) for installation state and verification commands.
