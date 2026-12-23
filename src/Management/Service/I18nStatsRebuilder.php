<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Service;

use Maatify\I18n\Repository\DomainLanguageSummaryRepositoryInterface;
use Maatify\I18n\Repository\KeyStatsRepositoryInterface;
use Maatify\I18n\Repository\SerializedDomainLanguageSummaryRepositoryInterface;
use Maatify\PhpPersistence\Transaction\Repository\TransactionRunnerInterface;

/**
 * Rebuilds the derived I18n statistics from authoritative keys and translations.
 */
final readonly class I18nStatsRebuilder
{
    public function __construct(
        private TransactionRunnerInterface $tx,
        private DomainLanguageSummaryRepositoryInterface $summaryRepository,
        private KeyStatsRepositoryInterface $keyStatsRepository,
    ) {}

    /**
     * Clear and rebuild the language summary and the key stats in one
     * transaction, joining a Host transaction when one is active. The result
     * depends only on the stored keys and translations, so a repeated run gives
     * the same facts. With the built-in summary repository, the rebuild holds
     * the summary write lock until the transaction ends. Key creation, renames
     * and moves, translation upserts and deletes, and language-code re-keying
     * take the same lock; key description updates do not.
     */
    public function fullRebuild(): void
    {
        $this->tx->run(function (): void {
            if ($this->summaryRepository instanceof SerializedDomainLanguageSummaryRepositoryInterface) {
                $this->summaryRepository->lockSummaryWrites();
            }

            // 1) Clear derived tables
            $this->summaryRepository->truncate();
            $this->keyStatsRepository->truncate();

            // 2) Rebuild derived tables
            $this->summaryRepository->rebuildAll();
            $this->keyStatsRepository->rebuildAll();
        });
    }
}
