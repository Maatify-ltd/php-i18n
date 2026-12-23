<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use Maatify\I18n\DTO\TranslationKeyDTO;
use Maatify\I18n\DTO\TranslationUpsertResultDTO;
use Maatify\I18n\Enum\I18nPolicyModeEnum;
use Maatify\I18n\Exception\TranslationKeyCreateFailedException;
use Maatify\I18n\Exception\TranslationUpsertFailedException;
use Maatify\I18n\Management\Command\CreateKeyCommand;
use Maatify\I18n\Management\Command\UpsertTranslationCommand;
use Maatify\I18n\Management\Service\TranslationWriteService;
use Maatify\I18n\Repository\DomainLanguageSummaryRepositoryInterface;
use Maatify\I18n\Repository\DomainRepositoryInterface;
use Maatify\I18n\Repository\DomainScopeRepositoryInterface;
use Maatify\I18n\Repository\KeyStatsRepositoryInterface;
use Maatify\I18n\Repository\ScopeRepositoryInterface;
use Maatify\I18n\Repository\TranslationKeyRepositoryInterface;
use Maatify\I18n\Repository\TranslationRepositoryInterface;
use Maatify\I18n\Service\I18nGovernancePolicyService;
use Maatify\I18n\Service\MissingCounterService;
use Maatify\PhpPersistence\Transaction\Repository\TransactionRunnerInterface;
use PHPUnit\Framework\TestCase;

/** A Host repository that returns no identity must fail the write before the derived counters change. */
final class CustomRepositoryIdentityFailureTest extends TestCase
{
    public function testCreateKeyRejectsAMissingIdentity(): void
    {
        $keys = $this->createStub(TranslationKeyRepositoryInterface::class);
        $keys->method('create')->willReturn(0);

        $this->expectException(TranslationKeyCreateFailedException::class);
        $this->writer($keys, $this->createStub(TranslationRepositoryInterface::class))
            ->createKey(new CreateKeyCommand('ct', 'home', 'title'));
    }

    public function testUpsertTranslationRejectsAMissingIdentity(): void
    {
        $keys = $this->createStub(TranslationKeyRepositoryInterface::class);
        $keys->method('getById')->willReturn(new TranslationKeyDTO(1, 'ct', 'home', 'title', null, '2026-01-01 00:00:00'));
        $translations = $this->createStub(TranslationRepositoryInterface::class);
        $translations->method('upsert')->willReturn(new TranslationUpsertResultDTO(0, true));

        $this->expectException(TranslationUpsertFailedException::class);
        $this->writer($keys, $translations)->upsertTranslation(new UpsertTranslationCommand('en', 1, 'Title', null));
    }

    private function writer(
        TranslationKeyRepositoryInterface $keys,
        TranslationRepositoryInterface $translations,
    ): TranslationWriteService {
        $runner = $this->createStub(TransactionRunnerInterface::class);
        $runner->method('run')->willReturnCallback(static fn(callable $operation): mixed => $operation());
        $summary = $this->createMock(DomainLanguageSummaryRepositoryInterface::class);
        $summary->expects(self::never())->method(self::anything());
        $keyStats = $this->createMock(KeyStatsRepositoryInterface::class);
        $keyStats->expects(self::never())->method(self::anything());

        return new TranslationWriteService(
            $runner,
            $keys,
            $translations,
            new I18nGovernancePolicyService(
                $this->createStub(ScopeRepositoryInterface::class),
                $this->createStub(DomainRepositoryInterface::class),
                $this->createStub(DomainScopeRepositoryInterface::class),
                I18nPolicyModeEnum::PERMISSIVE,
            ),
            new MissingCounterService($summary, $keys, $keyStats),
        );
    }
}
