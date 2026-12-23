<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Service;

use Maatify\I18n\DTO\DomainDTO;
use Maatify\I18n\Enum\LockModeEnum;
use Maatify\I18n\Exception\DomainAlreadyExistsException;
use Maatify\I18n\Exception\DomainInUseException;
use Maatify\I18n\Exception\DomainNotFoundException;
use Maatify\I18n\Exception\I18nInvalidArgumentException;
use Maatify\I18n\Management\Command\CreateDomainCommand;
use Maatify\I18n\Management\Command\UpdateDomainMetadataCommand;
use Maatify\I18n\Repository\DomainScopeRepositoryInterface;
use Maatify\I18n\Repository\TranslationKeyRepositoryInterface;
use Maatify\I18n\Repository\DomainRepositoryInterface;
use Maatify\PhpPersistence\Transaction\Repository\TransactionRunnerInterface;

/**
 * Domain governance mutations (create, metadata, active state, code change, ordering).
 *
 * Transaction owner: this service (persistence TransactionRunnerInterface; a
 * caller-owned outer transaction is joined, never committed / rolled back),
 * except moveToPosition(): the MySQL repository runs the move in its own
 * PdoTransactionRunner on the same connection, which joins an active
 * transaction in the same way.
 *
 * Code change: the target governance row is locked FOR UPDATE first, then
 * usage (domain mappings + keys) is checked with locking reads, and only then
 * the code changes - all in one transaction. Mutations that create usage of
 * this domain (key create / move, scope-domain assign) take SHARE locks on the
 * same row before they decide, so they serialize with a code change instead
 * of racing it.
 *
 * Ordering is delegated to maatify/php-persistence (ScopedOrderingManager).
 */
final readonly class I18nDomainManagementService
{
    public function __construct(
        private TransactionRunnerInterface $tx,
        private DomainRepositoryInterface $repository,
        private DomainScopeRepositoryInterface $domainScopes,
        private TranslationKeyRepositoryInterface $keys,
    ) {}

    /**
     * Create a domain at the end of the display order.
     *
     * @return int id of the new domain (appended to the display order)
     *
     * @throws DomainAlreadyExistsException
     * @throws \Maatify\I18n\Exception\I18nStorageException when Ordering or the PDO gateway reports a storage failure
     * @throws \Maatify\PhpPersistence\Transaction\Exception\TransactionExecutionException when the supported
     *         PdoTransactionRunner cannot begin or commit its owned transaction without a thrown PDO error
     * @throws \PDOException when PDO throws; it propagates unchanged
     */
    public function create(CreateDomainCommand $command): int
    {
        return $this->tx->run(function () use ($command): int {
            // Serialize concurrent position allocation (caller-owned lock for
            // ScopedOrderingManager::getNextPositionForUpdate()).
            $this->repository->lockOrderingScope();

            return $this->repository->create($command, $this->repository->nextPosition());
        });
    }

    /**
     * Update a locked domain. An unchanged stored value is a successful no-op.
     *
     * @throws DomainNotFoundException
     * @throws I18nInvalidArgumentException when id is not positive
     */
    public function updateMetadata(UpdateDomainMetadataCommand $command): void
    {
        $this->tx->run(function () use ($command): void {
            $current = $this->lockOrFail($command->id);

            if (($command->name === null || $command->name === $current->name)
                && ($command->description === null || $command->description === $current->description)) {
                return;
            }

            $this->repository->updateMetadata($command);
        });
    }

    /**
     * Persist the domain's active state; a non-positive ID raises
     * I18nInvalidArgumentException, setting the current state is a successful
     * no-op, and a missing domain raises DomainNotFoundException.
     *
     * @throws DomainNotFoundException
     * @throws I18nInvalidArgumentException when id is not positive
     */
    public function setActive(int $id, bool $isActive): void
    {
        if ($id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }

        $this->tx->run(function () use ($id, $isActive): void {
            $current = $this->lockOrFail($id);

            if ($current->isActive === $isActive) {
                return;
            }

            $this->repository->setActive($id, $isActive);
        });
    }

    /**
     * Change the code of a domain that no assignment or key uses. A used domain
     * is rejected even when newCode equals the current code. The code is stored
     * as supplied, without trimming.
     *
     * @throws DomainNotFoundException
     * @throws DomainInUseException  the current code is used by mappings or keys
     * @throws DomainAlreadyExistsException the new code is taken
     * @throws I18nInvalidArgumentException when id is not positive, or newCode is blank or longer than 64 characters
     */
    public function changeCode(int $id, string $newCode): void
    {
        if ($id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }

        if (trim($newCode) === '') {
            throw I18nInvalidArgumentException::emptyField('newCode');
        }

        if (mb_strlen($newCode, 'UTF-8') > 64) {
            throw I18nInvalidArgumentException::tooLong('newCode', 64);
        }

        $this->tx->run(function () use ($id, $newCode): void {
            $current = $this->lockOrFail($id);

            // Locking reads: they see the latest committed usage even inside an
            // outer transaction that already holds an older snapshot.
            if ($this->domainScopes->hasScopesForDomain($current->code, LockModeEnum::SHARE)
                || $this->keys->existsForDomain($current->code, LockModeEnum::SHARE)) {
                throw new DomainInUseException($current->code);
            }

            $this->repository->changeCode($id, $newCode);
        });
    }

    /**
     * Move to a display position (clamped by maatify/php-persistence).
     * A non-positive id or position raises I18nInvalidArgumentException before repository access.
     *
     * @throws DomainNotFoundException
     * @throws I18nInvalidArgumentException when id or position is not positive
     * @throws \Maatify\I18n\Exception\I18nStorageException when Ordering reports an execution or settlement failure,
     *         or the existing target did not move
     * @throws \Maatify\PhpPersistence\Transaction\Exception\TransactionExecutionException when the repository's
     *         owned transaction cannot begin or commit without a thrown PDO error
     * @throws \PDOException when PDO throws; it propagates unchanged
     */
    public function moveToPosition(int $id, int $position): void
    {
        if ($id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }

        if ($position <= 0) {
            throw I18nInvalidArgumentException::notPositive('position');
        }

        if (!$this->repository->moveToPosition($id, $position)) {
            throw new DomainNotFoundException((string) $id);
        }
    }

    /**
     * @throws DomainNotFoundException
     */
    private function lockOrFail(int $id): DomainDTO
    {
        $row = $this->repository->getById($id, LockModeEnum::UPDATE);

        if ($row === null) {
            throw new DomainNotFoundException((string) $id);
        }

        return $row;
    }
}
