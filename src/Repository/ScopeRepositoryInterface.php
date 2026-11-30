<?php

declare(strict_types=1);

namespace Maatify\I18n\Repository;

use Maatify\I18n\DTO\ScopeCollectionDTO;
use Maatify\I18n\DTO\ScopeDTO;
use Maatify\I18n\Enum\LockModeEnum;
use Maatify\I18n\Exception\ScopeAlreadyExistsException;
use Maatify\I18n\Management\Command\CreateScopeCommand;
use Maatify\I18n\Management\Command\UpdateScopeMetadataCommand;
use Maatify\I18n\Management\Criteria\ScopeListCriteria;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Persistence boundary of the scope governance table.
 *
 * Failure contract: a genuine "no row" is null / empty; a storage failure is
 * never reported that way (thrown PDOException propagates unchanged, a
 * non-throwing failure state becomes I18nStorageException).
 */
interface ScopeRepositoryInterface
{
    /**
     * @param LockModeEnum $lock SHARE/UPDATE require an active transaction
     */
    public function getByCode(string $code, LockModeEnum $lock = LockModeEnum::NONE): ?ScopeDTO;

    /** Returns null only when no scope row has this ID. */
    public function getById(int $id, LockModeEnum $lock = LockModeEnum::NONE): ?ScopeDTO;

    /**
     * Active scopes in display order (bounded governance list).
     */
    public function listActive(): ScopeCollectionDTO;

    /**
     * All scopes in display order (bounded governance list).
     */
    public function listAll(): ScopeCollectionDTO;

    /**
     * @return PageResultDTO<ScopeDTO>
     */
    public function search(ScopeListCriteria $criteria): PageResultDTO;

    /**
     * @throws ScopeAlreadyExistsException on a duplicate code (DB UNIQUE is the race authority)
     */
    public function create(CreateScopeCommand $command, int $sortOrder): int;

    /**
     * Applies only the metadata fields supplied by the command.
     *
     * @return bool true if the stored row changed; false if unchanged or missing
     */
    public function updateMetadata(UpdateScopeMetadataCommand $command): bool;

    /**
     * Persists the scope's active state.
     *
     * @return bool true if the stored row changed; false if unchanged or missing
     */
    public function setActive(int $id, bool $isActive): bool;

    /**
     * @throws ScopeAlreadyExistsException on a duplicate code
     */
    public function changeCode(int $id, string $newCode): void;

    /**
     * Next display position; the caller holds {@see self::lockOrderingScope()}.
     */
    public function nextPosition(): int;

    /**
     * Caller-owned lock for concurrent position allocation (active transaction).
     */
    public function lockOrderingScope(): void;

    /**
     * Move to a display position through maatify/php-persistence ordering.
     *
     * Callers pass a positive id and position. The Management service rejects
     * other values before calling the repository, and the built-in MySQL
     * implementation rejects them with I18nInvalidArgumentException before any
     * SQL. Other implementations keep their own handling of such input.
     *
     * The built-in MySQL implementation runs the move through PdoTransactionRunner on the same connection.
     * It owns the transaction when none is active, and otherwise joins the active Host transaction without
     * committing or rolling it back.
     *
     * @return bool true for a successful move or no-op, false only when the scope does not exist
     * @throws \Maatify\I18n\Exception\I18nInvalidArgumentException from the built-in MySQL implementation
     *         when id or position is not positive, before any SQL
     * @throws \Maatify\I18n\Exception\I18nStorageException from the built-in MySQL implementation when Ordering
     *         reports an execution or settlement failure, or the existing target did not move
     * @throws \Maatify\PhpPersistence\Transaction\Exception\TransactionExecutionException from the built-in
     *         MySQL implementation when its owned transaction cannot begin or commit without a thrown PDO error
     * @throws \PDOException when PDO throws; it propagates unchanged
     */
    public function moveToPosition(int $id, int $position): bool;
}
