<?php

declare(strict_types=1);

namespace Maatify\I18n\Repository;

use Maatify\I18n\DTO\DomainAssignmentDTO;
use Maatify\I18n\DTO\DomainCollectionDTO;
use Maatify\I18n\DTO\DomainDTO;
use Maatify\I18n\Enum\LockModeEnum;
use Maatify\I18n\Exception\DomainAlreadyExistsException;
use Maatify\I18n\Management\Command\CreateDomainCommand;
use Maatify\I18n\Management\Command\UpdateDomainMetadataCommand;
use Maatify\I18n\Management\Criteria\DomainListCriteria;
use Maatify\I18n\Management\Criteria\ScopeDomainListCriteria;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Persistence boundary of the domain governance table.
 *
 * Failure contract: a genuine "no row" is null / empty; a storage failure is
 * never reported that way (thrown PDOException propagates unchanged, a
 * non-throwing failure state becomes I18nStorageException).
 */
interface DomainRepositoryInterface
{
    /**
     * @param LockModeEnum $lock SHARE/UPDATE require an active transaction
     */
    public function getByCode(string $code, LockModeEnum $lock = LockModeEnum::NONE): ?DomainDTO;

    /** Returns null only when no domain row has this ID. */
    public function getById(int $id, LockModeEnum $lock = LockModeEnum::NONE): ?DomainDTO;

    /**
     * Active domains in display order (bounded governance list).
     */
    public function listActive(): DomainCollectionDTO;

    /**
     * All domains in display order (bounded governance list).
     */
    public function listAll(): DomainCollectionDTO;

    /**
     * Active domains among the given codes, in display order.
     *
     * @param list<string> $codes
     */
    public function listByCodes(array $codes): DomainCollectionDTO;

    /**
     * @return PageResultDTO<DomainDTO>
     */
    public function search(DomainListCriteria $criteria): PageResultDTO;

    /**
     * Domains with their assignment flag for one scope (paginated). Both
     * tables are Package-owned; the scope code is supplied by the caller.
     *
     * @return PageResultDTO<DomainAssignmentDTO>
     */
    public function pageWithAssignment(ScopeDomainListCriteria $criteria): PageResultDTO;

    /**
     * @throws DomainAlreadyExistsException on a duplicate code (DB UNIQUE is the race authority)
     */
    public function create(CreateDomainCommand $command, int $sortOrder): int;

    /**
     * Applies only the metadata fields supplied by the command.
     *
     * @return bool true if the stored row changed; false if unchanged or missing
     */
    public function updateMetadata(UpdateDomainMetadataCommand $command): bool;

    /**
     * Persists the domain's active state.
     *
     * @return bool true if the stored row changed; false if unchanged or missing
     */
    public function setActive(int $id, bool $isActive): bool;

    /**
     * @throws DomainAlreadyExistsException on a duplicate code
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
     * @return bool true for a successful move or no-op, false only when the domain does not exist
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
