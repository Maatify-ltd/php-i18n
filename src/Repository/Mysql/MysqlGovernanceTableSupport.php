<?php

declare(strict_types=1);

namespace Maatify\I18n\Repository\Mysql;

use LogicException;
use Maatify\I18n\Exception\I18nInvalidArgumentException;
use Maatify\I18n\Exception\I18nStorageException;
use Maatify\I18n\Enum\LockModeEnum;
use Maatify\PhpPersistence\Ordering\Config\ScopedOrderingConfig;
use Maatify\PhpPersistence\Ordering\Exception\OrderingExecutionException;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;
use Maatify\PhpPersistence\Pagination\Repository\PdoPaginator;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use Maatify\PhpPersistence\Pagination\ValueObject\SortWhitelist;
use Maatify\PhpPersistence\Transaction\Exception\TransactionExecutionException;
use Maatify\PhpPersistence\Transaction\Repository\PdoTransactionRunner;

/**
 * Persistence mechanics shared by the two governance tables (scopes, domains).
 *
 * Ordering and pagination are delegated to maatify/php-persistence. This class
 * supplies the domain queries and uses only trusted table identifiers from the
 * calling repository.
 */
final readonly class MysqlGovernanceTableSupport
{
    private const ORDERING_SLOTS = ['maa_i18n_scopes' => 1, 'maa_i18n_domains' => 2];
    private const NAME_LIMITS = ['maa_i18n_scopes' => 64, 'maa_i18n_domains' => 128];

    private ScopedOrderingConfig $orderingConfig;

    /**
     * @param non-empty-string $table trusted constant of the calling repository
     */
    public function __construct(
        private PdoGateway $gateway,
        private string $table,
        private ScopedOrderingManager $ordering = new ScopedOrderingManager(),
        private PdoPaginator $paginator = new PdoPaginator(),
    ) {
        $this->orderingConfig = new ScopedOrderingConfig(
            table: $table,
            scopeColumn: null,
            idColumn: 'id',
            orderColumn: 'sort_order',
            deletedAtColumn: null,
        );
    }

    /**
     * Update the supplied fields with one UPDATE on the same connection.
     * At least one field is supplied. Check the stored values under a row lock
     * when the input could be coerced by MySQL.
     *
     * @return bool whether a row changed
     */
    public function updateMetadata(int $id, ?string $name, ?string $description, string $operation): bool
    {
        $assignments = [];
        $differences = [];
        $params = ['id' => $id];
        $comparisonParams = [];
        $mayCoerce = false;
        // Each input byte can become up to four bytes in a utf8mb4 TEXT column.
        $comparisonLimits = ['name' => self::NAME_LIMITS[$this->table] ?? 0, 'description' => intdiv(65_535, 4)];

        foreach (['name' => $name, 'description' => $description] as $column => $value) {
            if ($value !== null) {
                $assignments[] = "$column = :$column";
                $differences[] = "NOT (CAST($column AS BINARY) <=> CAST(CONVERT(:compare_$column USING utf8mb4) AS BINARY))";
                $params[$column] = $value;
                $comparisonParams['compare_' . $column] = $value;
                $mayCoerce = $mayCoerce || strlen($value) > $comparisonLimits[$column] || !mb_check_encoding($value, 'UTF-8');
            }
        }

        $sql = 'UPDATE ' . $this->table . ' SET ' . implode(', ', $assignments) . ' WHERE id = :id';
        if ($mayCoerce) {
            return $this->gateway->writeAndCheckStoredChange(
                $sql,
                $params,
                'SELECT CAST(name AS BINARY) AS name, CAST(description AS BINARY) AS description FROM '
                    . $this->table . ' WHERE id = :id FOR UPDATE',
                $id,
                $operation,
            );
        }

        return $this->gateway->write(
            $sql . ' AND (' . implode(' OR ', $differences) . ')',
            $params + $comparisonParams,
            $operation,
        ) > 0;
    }

    /** Update the active flag only if the stored value differs. */
    public function setActive(int $id, bool $isActive, string $operation): bool
    {
        $flag = $isActive ? 1 : 0;

        return $this->gateway->write(
            'UPDATE ' . $this->table . ' SET is_active = :is_active WHERE id = :id AND is_active <> :compare_active',
            ['id' => $id, 'is_active' => $flag, 'compare_active' => $flag],
            $operation,
        ) > 0;
    }

    /**
     * Next display position (max + 1). The caller owns the transaction and
     * must hold {@see self::lockOrderingScope()} for concurrent creates.
     *
     * @throws I18nStorageException if Ordering reports an execution failure
     * @throws \PDOException if PDO throws while reading
     */
    public function nextPosition(): int
    {
        try {
            return $this->ordering->getNextPositionForUpdate($this->gateway->pdo(), $this->orderingConfig);
        } catch (OrderingExecutionException $failure) {
            throw new I18nStorageException($this->table . '.nextPosition', $failure);
        }
    }

    /**
     * Lock the table's reserved slot before allocating or moving a position,
     * including when the ordering table is empty. The caller retains the lock
     * until its transaction ends.
     */
    public function lockOrderingScope(): void
    {
        $this->assertInTransaction();

        $slot = self::ORDERING_SLOTS[$this->table] ?? throw new LogicException('Unknown governance ordering table.');
        $this->gateway->write(
            'INSERT INTO maa_i18n_language_write_locks (id) VALUES (:id)
             ON DUPLICATE KEY UPDATE id = id',
            ['id' => $slot],
            $this->table . '.lockOrdering',
        );
    }

    /**
     * An unsuccessful settlement stops the move before the follow-up read.
     * The transaction owner decides how to resolve the transaction and connection.
     *
     * @return bool false only when the target is missing
     * @throws I18nInvalidArgumentException if id or position is not positive, before any SQL
     * @throws I18nStorageException if Ordering reports an execution or transaction-control failure, the follow-up
     *                              read fails without throwing, or the existing target did not move
     * @throws TransactionExecutionException if the outer runner cannot start or commit its own transaction
     * @throws \PDOException if PDO throws
     */
    public function moveToPosition(int $id, int $position): bool
    {
        if ($id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }

        if ($position <= 0) {
            throw I18nInvalidArgumentException::notPositive('position');
        }

        $pdo = $this->gateway->pdo();

        return (new PdoTransactionRunner($pdo))->run(function () use ($pdo, $id, $position): bool {
            $this->lockOrderingScope();

            try {
                $moved = $this->ordering->moveWithinScope($pdo, $this->orderingConfig, null, $id, $position);
            } catch (OrderingExecutionException|TransactionExecutionException $failure) {
                throw new I18nStorageException($this->table . '.moveToPosition', $failure);
            }

            if ($moved) {
                return true;
            }

            // The ordering scope is still locked. Use a current read even if the Host
            // opened a repeatable-read snapshot before the target became visible.
            $target = $this->gateway->fetchOne(
                'SELECT id FROM ' . $this->table . ' WHERE id = :id FOR UPDATE',
                ['id' => $id],
                $this->table . '.moveTarget',
            );

            if ($target !== null) {
                throw new I18nStorageException($this->table . '.moveToPosition');
            }

            return false;
        });
    }

    /** Raise LogicException when a locking read has no active transaction. */
    public function assertInTransaction(): void
    {
        if (!$this->gateway->pdo()->inTransaction()) {
            throw new LogicException('A locking read requires an active transaction.');
        }
    }

    /**
     * Return the SQL suffix from LockModeEnum; NONE needs no transaction,
     * while SHARE/UPDATE require one and otherwise raise LogicException.
     */
    public function lockSuffix(LockModeEnum $lock): string
    {
        if ($lock !== LockModeEnum::NONE) {
            $this->assertInTransaction();
        }

        return $lock->sqlSuffix();
    }

    /**
     * @template TItem of array<array-key, mixed>|object
     *
     * @param list<string>                         $where   AND-ed trusted predicates (alias `s`)
     * @param array<string, string|int|bool|null>  $params  values bound by name
     * @param callable(array<string, mixed>): TItem $mapper
     *
     * @return PageResultDTO<TItem>
     */
    public function page(
        string $selectColumns,
        string $from,
        array $where,
        array $params,
        PageRequest $request,
        callable $mapper,
        string $countFrom = '',
    ): PageResultDTO {
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $countFrom = $countFrom === '' ? $from : $countFrom;

        $descriptor = new PdoPaginationQueryDescriptor(
            totalSql: 'SELECT COUNT(*) FROM ' . $this->table,
            totalParams: [],
            filteredCountSql: 'SELECT COUNT(*) ' . $countFrom . $whereSql,
            filteredCountParams: $params,
            dataSql: 'SELECT ' . $selectColumns . ' ' . $from . $whereSql,
            dataParams: $params,
        );

        $config = new PaginationConfig(
            sortWhitelist: new SortWhitelist([
                'id' => 's.id',
                'code' => 's.code',
                'name' => 's.name',
                'is_active' => 's.is_active',
                'sort_order' => 's.sort_order',
                'created_at' => 's.created_at',
            ]),
            defaultSortBy: 'sort_order',
            defaultSortDirection: SortDirectionEnum::ASC,
            tieBreakerSortBy: 'id',
            tieBreakerDirection: SortDirectionEnum::ASC,
        );

        return $this->paginator->paginate($this->gateway->pdo(), $descriptor, $request, $config, $mapper);
    }
}
