<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Integration;

use Maatify\I18n\Management\Command\UpdateDomainMetadataCommand;
use Maatify\I18n\Management\Command\UpdateScopeMetadataCommand;
use Maatify\I18n\Repository\Mysql\MysqlDomainRepository;
use Maatify\I18n\Repository\Mysql\MysqlScopeRepository;
use Maatify\I18n\Repository\Mysql\MysqlTranslationKeyRepository;
use Maatify\I18n\Tests\Support\MysqlIntegrationTestCase;
use Maatify\I18n\Tests\Support\MysqlTestEnvironment;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class RepositoryMutationReturnContractTest extends MysqlIntegrationTestCase
{
    /** @return iterable<string, array{bool}> */
    public static function foundRowsModes(): iterable
    {
        yield 'FOUND_ROWS off' => [false];
        yield 'FOUND_ROWS on' => [true];
    }

    #[DataProvider('foundRowsModes')]
    public function testGenericCommandUpdatesReportChangedRowsInEitherMode(bool $foundRows): void
    {
        $scopeId = $this->scalarInt("SELECT id FROM maa_i18n_scopes WHERE code = 'ct'");
        $domainId = $this->scalarInt("SELECT id FROM maa_i18n_domains WHERE code = 'home'");
        $keyId = $this->createKey('ct', 'home', 'description', 'original');

        $credentials = MysqlTestEnvironment::credentials();
        self::assertNotNull($credentials);
        $pdo = MysqlTestEnvironment::connect($credentials, foundRows: $foundRows);
        $pdo->exec('USE `' . self::schemaName() . '`');
        $scopes = new MysqlScopeRepository($pdo);
        $domains = new MysqlDomainRepository($pdo);
        $keys = new MysqlTranslationKeyRepository($pdo);

        self::assertTrue($scopes->updateMetadata(new UpdateScopeMetadataCommand($scopeId, 'Website renamed')));
        self::assertFalse($scopes->updateMetadata(new UpdateScopeMetadataCommand($scopeId, 'Website renamed')));
        self::assertFalse($scopes->updateMetadata(new UpdateScopeMetadataCommand(999999, 'Missing')));
        self::assertTrue($scopes->updateMetadata(new UpdateScopeMetadataCommand($scopeId, 'website renamed', 'About')));
        self::assertFalse($scopes->updateMetadata(new UpdateScopeMetadataCommand($scopeId, 'website renamed', 'About')));
        self::assertTrue($scopes->updateMetadata(new UpdateScopeMetadataCommand($scopeId, 'Website renamed')));
        self::assertTrue($scopes->updateMetadata(new UpdateScopeMetadataCommand($scopeId, description: 'About ')));
        self::assertTrue($scopes->setActive($scopeId, false));
        self::assertFalse($scopes->setActive($scopeId, false));
        self::assertFalse($scopes->setActive(999999, false));

        self::assertTrue($domains->updateMetadata(new UpdateDomainMetadataCommand($domainId, 'Home renamed')));
        self::assertFalse($domains->updateMetadata(new UpdateDomainMetadataCommand($domainId, 'Home renamed')));
        self::assertFalse($domains->updateMetadata(new UpdateDomainMetadataCommand(999999, 'Missing')));
        self::assertTrue($domains->updateMetadata(new UpdateDomainMetadataCommand($domainId, description: 'Résumé')));
        self::assertTrue($domains->updateMetadata(new UpdateDomainMetadataCommand($domainId, description: 'Resume')));
        self::assertFalse($domains->updateMetadata(new UpdateDomainMetadataCommand($domainId, description: 'Resume')));
        self::assertTrue($domains->setActive($domainId, false));
        self::assertFalse($domains->setActive($domainId, false));
        self::assertFalse($domains->setActive(999999, false));

        self::assertTrue($keys->updateDescription($keyId, 'updated'));
        self::assertFalse($keys->updateDescription($keyId, 'updated'));
        self::assertFalse($keys->updateDescription(999999, 'missing'));
        self::assertTrue($keys->updateDescription($keyId, 'Updated '));
        self::assertTrue($keys->updateDescription($keyId, null));
        self::assertFalse($keys->updateDescription($keyId, null));
        self::assertFalse($keys->updateDescription(999999, null));
        self::assertTrue($keys->updateDescription($keyId, 'updated'));

        // The public Services keep successful idempotent requests successful.
        $this->scopeManagement->updateMetadata(new UpdateScopeMetadataCommand($scopeId, 'Website renamed'));
        $this->scopeManagement->setActive($scopeId, false);
        $this->domainManagement->updateMetadata(new UpdateDomainMetadataCommand($domainId, 'Home renamed'));
        $this->domainManagement->setActive($domainId, false);
        $this->writer->updateKeyDescription($keyId, 'updated');
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function storageCoercionModes(): iterable
    {
        foreach (['', 'STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES'] as $sqlMode) {
            foreach (self::foundRowsModes() as $label => [$foundRows]) {
                foreach (['owned' => false, 'host' => true] as $owner => $hostOwned) {
                    yield ($sqlMode ?: 'permissive') . ' / ' . $label . ' / ' . $owner => [
                        $sqlMode, $foundRows, $hostOwned,
                    ];
                }
            }
        }
    }

    #[DataProvider('storageCoercionModes')]
    public function testChangedRowsUseStoredValuesWhenMysqlCanTruncate(
        string $sqlMode,
        bool $foundRows,
        bool $hostOwned,
    ): void {
        $scopeId = $this->scalarInt("SELECT id FROM maa_i18n_scopes WHERE code = 'ct'");
        $domainId = $this->scalarInt("SELECT id FROM maa_i18n_domains WHERE code = 'home'");
        $keyId = $this->createKey('ct', 'home', 'coerced-description', 'initial');

        $credentials = MysqlTestEnvironment::credentials();
        self::assertNotNull($credentials);
        $pdo = MysqlTestEnvironment::connect($credentials, foundRows: $foundRows);
        $pdo->exec('USE `' . self::schemaName() . '`');
        $pdo->exec("SET SESSION sql_mode = '$sqlMode'");
        $keys = new MysqlTranslationKeyRepository($pdo);
        $scopes = new MysqlScopeRepository($pdo);
        $domains = new MysqlDomainRepository($pdo);
        $keyDescription = str_repeat('é', 255);
        $textDescription = str_repeat('é', 32_767) . 'a';
        $updates = [
            [static fn(string $text): bool => $keys->updateDescription($keyId, $text), $keyDescription],
            [static fn(string $text): bool => $scopes->updateMetadata(
                new UpdateScopeMetadataCommand($scopeId, description: $text),
            ), $textDescription],
            [static fn(string $text): bool => $domains->updateMetadata(
                new UpdateDomainMetadataCommand($domainId, description: $text),
            ), $textDescription],
        ];

        if ($hostOwned) {
            $pdo->beginTransaction();
        }

        try {
            foreach ($updates as [$update, $stored]) {
                self::assertTrue($update($stored));
                if ($sqlMode === '') {
                    self::assertFalse($update($stored . 'x'));
                    $different = substr_replace($stored, 'è', 0, 2);
                    self::assertTrue($update($different . 'x'));
                    self::assertFalse($update($different . 'x'));
                } else {
                    try {
                        $update($stored . 'x');
                        self::fail('An overlong value must retain the strict-mode MySQL error.');
                    } catch (PDOException $failure) {
                        self::assertSame(1406, $failure->errorInfo[1] ?? null);
                    }
                    self::assertFalse($update($stored));
                }
                self::assertSame($hostOwned, $pdo->inTransaction());
            }

            // MySQL also truncates excess VARCHAR spaces in strict mode.
            self::assertTrue($keys->updateDescription($keyId, str_repeat('b', 255)));
            self::assertFalse($keys->updateDescription($keyId, str_repeat('b', 255) . ' '));
            self::assertFalse($keys->updateDescription(999999, $keyDescription . 'x'));
            self::assertSame($hostOwned, $pdo->inTransaction());
            self::assertSame(str_repeat('b', 255), $keys->getById($keyId)?->description);
            $mode = $pdo->query('SELECT @@SESSION.sql_mode');
            self::assertNotFalse($mode);
            self::assertSame($sqlMode, $mode->fetchColumn());
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }

        self::assertSame($hostOwned ? 'initial' : str_repeat('b', 255), $this->keys->getById($keyId)?->description);
    }

    public function testDeleteMutationsReportBooleanResultsAndKeepServiceDerivedState(): void
    {
        $keyId = $this->createKey('ct', 'home', 'repository-delete');
        $this->upsert('ar', $keyId, 'stored', null);

        self::assertTrue($this->translations->deleteByLanguageAndKey('ar', $keyId));
        self::assertFalse($this->translations->deleteByLanguageAndKey('ar', $keyId));

        $serviceKeyId = $this->createKey('ct', 'home', 'service-delete');
        $this->upsert('ar', $serviceKeyId, 'stored', null);
        self::assertNotNull($this->summary->getRow('ct', 'home', 'ar'));

        $this->writer->deleteTranslation('ar', $serviceKeyId);

        self::assertNull($this->translations->getByLanguageAndKey('ar', $serviceKeyId));
        self::assertNull($this->summary->getRow('ct', 'home', 'ar'));

        self::assertTrue($this->domainScopes->unassign('ct', 'home'));
        self::assertFalse($this->domainScopes->unassign('ct', 'home'));
    }
}
