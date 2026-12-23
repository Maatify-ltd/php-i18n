<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Integration;

use DateTimeZone;
use Maatify\I18n\Enum\I18nPolicyModeEnum;
use Maatify\I18n\Management\Command\CreateDomainCommand;
use Maatify\I18n\Management\Command\CreateKeyCommand;
use Maatify\I18n\Management\Command\CreateScopeCommand;
use Maatify\I18n\Management\Command\UpsertTranslationCommand;
use Maatify\I18n\Management\Service\I18nDomainManagementService;
use Maatify\I18n\Management\Service\I18nScopeDomainManagementService;
use Maatify\I18n\Management\Service\I18nScopeManagementService;
use Maatify\I18n\Management\Service\TranslationKeyPreviewService;
use Maatify\I18n\Management\Service\TranslationWriteService;
use Maatify\I18n\Repository\Mysql\MysqlDomainLanguageSummaryRepository;
use Maatify\I18n\Repository\Mysql\MysqlDomainRepository;
use Maatify\I18n\Repository\Mysql\MysqlDomainScopeRepository;
use Maatify\I18n\Repository\Mysql\MysqlKeyStatsRepository;
use Maatify\I18n\Repository\Mysql\MysqlScopeRepository;
use Maatify\I18n\Repository\Mysql\MysqlTranslationKeyPreviewRepository;
use Maatify\I18n\Repository\Mysql\MysqlTranslationKeyRepository;
use Maatify\I18n\Repository\Mysql\MysqlTranslationRepository;
use Maatify\I18n\Service\I18nGovernancePolicyService;
use Maatify\I18n\Service\MissingCounterService;
use Maatify\I18n\Tests\Support\MysqlIntegrationTestCase;
use Maatify\I18n\Tests\Support\PreviewTestClock;
use Maatify\I18n\ValueObject\PreviewTarget;
use Maatify\PhpPersistence\Transaction\Repository\PdoTransactionRunner;
use Maatify\SharedCommon\Infrastructure\SystemClock;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Writes that I18n reports as successful must be committed when the call
 * returns, whatever `completion_type` the Host configured for its session.
 *
 * With CHAIN, an unqualified COMMIT opens another transaction: later writes
 * join it as if the Host owned it and vanish with the connection. With
 * RELEASE, the server closes the session after the first commit. Each case
 * observes the stored rows from a separate session.
 */
final class SessionCompletionTypeTest extends MysqlIntegrationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $sql = file_get_contents(dirname(__DIR__, 2) . '/schema/translation-key-preview.sql');
        self::assertIsString($sql);
        self::$pdo?->exec($sql);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function completionTypes(): iterable
    {
        yield 'NO_CHAIN' => ['NO_CHAIN'];
        yield 'CHAIN' => ['CHAIN'];
        yield 'RELEASE' => ['RELEASE'];
    }

    #[DataProvider('completionTypes')]
    public function testManagementWritesAreCommittedWhenEachCallReturns(string $completionType): void
    {
        $host = self::hostConnection($completionType);
        $transactions = new PdoTransactionRunner($host);
        $scopes = new MysqlScopeRepository($host);
        $domains = new MysqlDomainRepository($host);
        $domainScopes = new MysqlDomainScopeRepository($host);
        $keys = new MysqlTranslationKeyRepository($host);
        $policy = new I18nGovernancePolicyService($scopes, $domains, $domainScopes, I18nPolicyModeEnum::STRICT);
        $counter = new MissingCounterService(
            new MysqlDomainLanguageSummaryRepository($host),
            $keys,
            new MysqlKeyStatsRepository($host),
        );
        $scopeManagement = new I18nScopeManagementService($transactions, $scopes, $domainScopes, $keys);
        $writer = new TranslationWriteService(
            $transactions,
            $keys,
            new MysqlTranslationRepository($host, new SystemClock(new DateTimeZone('UTC'))),
            $policy,
            $counter,
        );

        $scopeId = $scopeManagement->create(new CreateScopeCommand('shop', 'Shop'));
        $this->assertCommitted($host, 1, "maa_i18n_scopes WHERE code = 'shop'");

        (new I18nDomainManagementService($transactions, $domains, $domainScopes, $keys))
            ->create(new CreateDomainCommand('cart', 'Cart'));
        $this->assertCommitted($host, 1, "maa_i18n_domains WHERE code = 'cart'");

        (new I18nScopeDomainManagementService($transactions, $scopes, $domains, $domainScopes))->assign('shop', 'cart');
        $this->assertCommitted($host, 1, "maa_i18n_domain_scopes WHERE scope_code = 'shop' AND domain_code = 'cart'");

        $keyId = $writer->createKey(new CreateKeyCommand('shop', 'cart', 'title'));
        $this->assertCommitted($host, 1, 'maa_i18n_keys WHERE id = ' . $keyId);

        $writer->upsertTranslation(new UpsertTranslationCommand('en', $keyId, 'Cart', null));
        $this->assertCommitted($host, 1, 'maa_i18n_translations WHERE key_id = ' . $keyId . " AND value = 'Cart'");

        $scopeManagement->moveToPosition($scopeId, 1);
        $this->assertCommitted($host, 1, "maa_i18n_scopes WHERE code = 'shop' AND sort_order = 1");
    }

    #[DataProvider('completionTypes')]
    public function testPreviewActivationIsCommittedWhenTheCallReturns(string $completionType): void
    {
        $host = self::hostConnection($completionType);
        $clock = new PreviewTestClock();
        $service = new TranslationKeyPreviewService(new MysqlTranslationKeyPreviewRepository($host), $clock);
        $targets = [new PreviewTarget('web', 'checkout')];

        foreach (['first', 'second'] as $activation) {
            $preview = $service->activate($targets, $clock->now()->modify('+5 minutes'));
            $this->assertCommitted(
                $host,
                1,
                'maa_i18n_translation_key_previews WHERE id = ' . $preview->id,
                $activation . ' activation',
            );
        }
    }

    #[DataProvider('completionTypes')]
    public function testAHostTransactionStaysOwnedByTheHost(string $completionType): void
    {
        $host = self::hostConnection($completionType);
        $scopes = new MysqlScopeRepository($host);
        $management = new I18nScopeManagementService(
            new PdoTransactionRunner($host),
            $scopes,
            new MysqlDomainScopeRepository($host),
            new MysqlTranslationKeyRepository($host),
        );

        $host->beginTransaction();
        $management->create(new CreateScopeCommand('draft', 'Draft'));
        self::assertTrue($host->inTransaction());
        self::assertSame(0, $this->scalarInt("SELECT COUNT(*) FROM maa_i18n_scopes WHERE code = 'draft'"));

        $host->exec('ROLLBACK AND NO CHAIN NO RELEASE');
        self::assertFalse($host->inTransaction());
        self::assertSame(0, $this->scalarInt("SELECT COUNT(*) FROM maa_i18n_scopes WHERE code = 'draft'"));
    }

    private static function hostConnection(string $completionType): PDO
    {
        $host = self::newConnection();
        $host->exec("SET SESSION completion_type = '" . $completionType . "'");

        return $host;
    }

    private function assertCommitted(PDO $host, int $expected, string $from, string $message = ''): void
    {
        self::assertFalse($host->inTransaction(), $message . ' left a transaction open on the Host connection');
        self::assertSame($expected, $this->scalarInt('SELECT COUNT(*) FROM ' . $from), $message . ' is not committed');
    }
}
