<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Service;

use Maatify\I18n\Enum\LockModeEnum;
use Maatify\I18n\Exception\LanguageCodeAlreadyInUseException;
use Maatify\I18n\Exception\I18nInvalidArgumentException;
use Maatify\I18n\Exception\TranslationKeyAlreadyExistsException;
use Maatify\I18n\Exception\TranslationKeyCreateFailedException;
use Maatify\I18n\Exception\TranslationKeyNotFoundException;
use Maatify\I18n\Exception\TranslationUpsertFailedException;
use Maatify\I18n\Management\Command\CreateKeyCommand;
use Maatify\I18n\Management\Command\RenameKeyCommand;
use Maatify\I18n\Management\Command\UpsertTranslationCommand;
use Maatify\I18n\Repository\GuardedLanguageRekeyRepositoryInterface;
use Maatify\I18n\Repository\TranslationKeyRepositoryInterface;
use Maatify\I18n\Repository\TranslationRepositoryInterface;
use Maatify\I18n\Service\I18nGovernancePolicyService;
use Maatify\I18n\Service\MissingCounterService;
use Maatify\I18n\ValueObject\LanguageCode;
use Maatify\PhpPersistence\Transaction\Repository\TransactionRunnerInterface;

/**
 * Key and translation mutations.
 *
 * Transaction owner: this service, through the shared persistence
 * TransactionRunnerInterface (owns BEGIN/COMMIT/ROLLBACK when no transaction is
 * active; participates in a caller-owned one and never commits / rolls it back;
 * the original Throwable is preserved).
 *
 * Concurrency: a mutation that CREATES usage of a scope / domain (create key,
 * move key) first takes SHARE locks on those governance rows (scope, then
 * domain, then mapping). A scope / domain code change takes the UPDATE lock on
 * the same row before checking usage, so "unused -> usage created -> code
 * changed" cannot orphan keys. The repository enforces uniqueness against the
 * current write and reports duplicates as
 * {@see TranslationKeyAlreadyExistsException}. Every mutation here
 * except updateKeyDescription() takes the summary lock before governance, key,
 * and language locks when the summary repository provides one.
 */
final readonly class TranslationWriteService
{
    public function __construct(
        private TransactionRunnerInterface $tx,
        private TranslationKeyRepositoryInterface $keyRepository,
        private TranslationRepositoryInterface $translationRepository,
        private I18nGovernancePolicyService $governancePolicy,
        private MissingCounterService $missingCounter,
    ) {}

    /**
     * Create a key whose target passes the governance policy, and update the
     * derived counters in the same transaction.
     *
     * @return int id of the new key
     *
     * @throws \Maatify\I18n\Exception\ScopeNotAllowedException when the policy rejects the scope
     * @throws \Maatify\I18n\Exception\DomainNotAllowedException when the policy rejects the domain
     * @throws \Maatify\I18n\Exception\DomainScopeViolationException when the domain is not assigned to the scope
     * @throws TranslationKeyAlreadyExistsException
     * @throws TranslationKeyCreateFailedException when a repository returns no positive id
     */
    public function createKey(CreateKeyCommand $command): int
    {
        return $this->tx->run(function () use ($command): int {
            $this->missingCounter->lockSummaryWrites();

            $this->governancePolicy
                ->assertScopeAndDomainAllowedForUsage($command->scope, $command->domain);

            $id = $this->keyRepository->create($command);

            if ($id <= 0) {
                throw new TranslationKeyCreateFailedException(
                    $command->scope,
                    $command->domain,
                    $command->key,
                );
            }

            // Must stay inside same TX
            $this->missingCounter->onKeyCreated($id);

            return $id;
        });
    }

    /**
     * Rename or move a key. The target must pass the governance policy even when
     * its scope and domain do not change; the current scope and domain are not
     * checked. Translations keep the key ID, and a move rebuilds the derived
     * summaries of both scope/domain pairs in the same transaction.
     *
     * @throws TranslationKeyNotFoundException
     * @throws \Maatify\I18n\Exception\ScopeNotAllowedException when the policy rejects the target scope
     * @throws \Maatify\I18n\Exception\DomainNotAllowedException when the policy rejects the target domain
     * @throws \Maatify\I18n\Exception\DomainScopeViolationException when the target domain is not assigned to the scope
     * @throws TranslationKeyAlreadyExistsException
     */
    public function renameKey(RenameKeyCommand $command): void
    {
        $this->tx->run(function () use ($command): void {
            $this->missingCounter->lockSummaryWrites();

            // Governance first (lock order), then the key row.
            $this->governancePolicy
                ->assertScopeAndDomainAllowedForUsage($command->scope, $command->domain);

            $existingKey = $this->keyRepository->getById($command->keyId, LockModeEnum::UPDATE);

            if ($existingKey === null) {
                throw new TranslationKeyNotFoundException($command->keyId);
            }

            $oldScope  = $existingKey->scope;
            $oldDomain = $existingKey->domain;

            $this->keyRepository->rename($command);

            /*
             * If scope/domain changed -> adjust the derived summary layer for the
             * old and the new (scope, domain). Must stay inside the same TX.
             */
            if ($oldScope !== $command->scope || $oldDomain !== $command->domain) {
                $this->missingCounter->onKeyMoved(
                    $oldScope,
                    $oldDomain,
                    $command->scope,
                    $command->domain,
                );
            }
        });
    }

    /**
     * Update the locked key. An unchanged stored description is a successful no-op.
     *
     * @throws TranslationKeyNotFoundException
     * @throws I18nInvalidArgumentException when keyId is not positive
     */
    public function updateKeyDescription(
        int $keyId,
        string $description,
    ): void {
        if ($keyId <= 0) {
            throw I18nInvalidArgumentException::notPositive('keyId');
        }

        $this->tx->run(function () use ($keyId, $description): void {
            $key = $this->keyRepository->getById($keyId, LockModeEnum::UPDATE);
            if ($key === null) {
                throw new TranslationKeyNotFoundException($keyId);
            }

            if ($key->description === $description) {
                return;
            }

            $this->keyRepository->updateDescription($keyId, $description);
        });
    }

    /**
     * Upsert the translation of an exact language scope.
     *
     * `languageCode === null` is the exact unlocalized scope. The code is
     * checked against the technical storage contract only (ADR-019); whether
     * the language exists / is active / is supported is Host policy. The value
     * and type are replaced together, so a null type clears a stored type.
     *
     * @return int id of the inserted or updated translation row
     *
     * @throws TranslationKeyNotFoundException
     * @throws TranslationUpsertFailedException when a repository returns no positive id
     * @throws \PDOException when the MySQL write or transaction fails
     */
    public function upsertTranslation(UpsertTranslationCommand $command): int
    {
        return $this->tx->run(function () use ($command): int {
            $this->missingCounter->lockSummaryWrites();

            // Keep the current key placement stable through the counter refresh.
            if ($this->keyRepository->getById($command->keyId, LockModeEnum::SHARE) === null) {
                throw new TranslationKeyNotFoundException($command->keyId);
            }

            $result = $this->translationRepository->upsert(
                $command->languageCode,
                $command->keyId,
                $command->value,
                $command->type,
            );

            if ($result->id <= 0) {
                throw new TranslationUpsertFailedException(
                    $command->languageCode,
                    $command->keyId,
                );
            }

            if ($result->created) {
                // Must be inside same TX
                $this->missingCounter->onTranslationCreated(
                    $command->languageCode,
                    $command->keyId,
                    LockModeEnum::SHARE,
                );
            }

            return $result->id;
        });
    }

    /**
     * Delete the translation from its exact nullable language scope; null is
     * unlocalized and a non-null code is technically validated without
     * normalization. A non-positive key ID raises
     * I18nInvalidArgumentException, an invalid code raises
     * InvalidLanguageCodeException, and a missing key raises
     * TranslationKeyNotFoundException. A missing exact translation is a
     * successful no-op; when a row is deleted, derived counters are updated in
     * the same transaction.
     *
     * @throws TranslationKeyNotFoundException
     * @throws I18nInvalidArgumentException when keyId is not positive
     * @throws \Maatify\I18n\Exception\InvalidLanguageCodeException
     */
    public function deleteTranslation(
        ?string $languageCode,
        int $keyId,
    ): void {
        if ($keyId <= 0) {
            throw I18nInvalidArgumentException::notPositive('keyId');
        }

        $exactCode = LanguageCode::fromNullable($languageCode)->value();

        $this->tx->run(function () use ($exactCode, $keyId): void {
            $this->missingCounter->lockSummaryWrites();

            if ($this->keyRepository->getById($keyId, LockModeEnum::SHARE) === null) {
                throw new TranslationKeyNotFoundException($keyId);
            }

            $deleted = $this->translationRepository
                ->deleteByLanguageAndKey($exactCode, $keyId);

            if ($deleted) {
                // Must be inside same TX
                $this->missingCounter->onTranslationDeleted(
                    $exactCode,
                    $keyId,
                    LockModeEnum::SHARE,
                );
            }
        });
    }

    /**
     * Explicit language-code identity migration (ADR-019 §6).
     *
     * Re-keys every authoritative translation of `$oldCode` to `$newCode` and
     * recomputes the affected derived summary rows, inside one I18n
     * transaction (or the caller's, when one is already open).
     *
     * The Host orchestrates this together with its own language registry
     * rename. I18n does not validate either code semantically; it fails hard
     * when `$newCode` already owns translations so no rows are merged or lost.
     *
     * @return int number of re-keyed translations; 0 without any storage access when both codes are equal
     *
     * @throws \Maatify\I18n\Exception\InvalidLanguageCodeException
     * @throws LanguageCodeAlreadyInUseException
     */
    public function rekeyLanguageCode(string $oldCode, string $newCode): int
    {
        $oldCode = (string) LanguageCode::fromNullable($oldCode)->value();
        $newCode = (string) LanguageCode::fromNullable($newCode)->value();

        if ($oldCode === $newCode) {
            return 0;
        }

        return $this->tx->run(function () use ($oldCode, $newCode): int {
            $this->missingCounter->lockSummaryWrites();

            if (!$this->translationRepository instanceof GuardedLanguageRekeyRepositoryInterface
                && $this->translationRepository->hasAnyForLanguage($newCode)
            ) {
                throw new LanguageCodeAlreadyInUseException($newCode);
            }

            $rekeyed = $this->translationRepository->rekeyLanguageCode($oldCode, $newCode);

            // Must be inside same TX
            $this->missingCounter->onLanguageCodeRekeyed($oldCode, $newCode);

            return $rekeyed;
        });
    }
}
