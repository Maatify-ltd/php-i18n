<?php

/**
 * @copyright   ©2026 Maatify.dev
 * @Library     maatify/php-i18n
 * @Project     maatify:php-i18n
 * @author      Mohamed Abdulalim (megyptm) <mohamed@maatify.dev>
 * @since       2026-10-01 00:00
 * @see         https://www.maatify.dev Maatify.dev
 * @link        https://github.com/Maatify-ltd/php-i18n view Project on GitHub
 * @note        Distributed in the hope that it will be useful - WITHOUT WARRANTY.
 */

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use Maatify\I18n\Exception\I18nExceptionInterface;
use Maatify\I18n\Exception\I18nStorageException;
use Maatify\I18n\Repository\Mysql\PdoGateway;
use Maatify\PhpPersistence\Transaction\Exception\TransactionExecutionException;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * GA-F06 at the lowest level, without any database: how PDO result states are
 * classified. A genuine "no row" is the ONLY thing that may become null / empty
 * / false; every non-throwing failure state is an I18nStorageException, and a
 * thrown PDOException is never touched.
 */
final class PdoGatewayFailureStatesTest extends TestCase
{
    private const UPDATE = 'UPDATE example SET value = :value WHERE id = :id';
    private const LOCKED_READ = 'SELECT value FROM example WHERE id = :id FOR UPDATE';

    private static function gateway(?PDOStatement $stmt, bool $prepareFails = false): PdoGateway
    {
        return new PdoGateway(new class ($stmt, $prepareFails) extends PDO {
            public function __construct(private readonly ?PDOStatement $stmt, private readonly bool $prepareFails) {}

            /**
             * @param array<array-key, mixed> $options
             */
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                return $this->prepareFails || $this->stmt === null ? false : $this->stmt;
            }
        });
    }

    private static function statement(bool $executeOk, mixed $fetchResult, string $errorCode): PDOStatement
    {
        return new class ($executeOk, $fetchResult, $errorCode) extends PDOStatement {
            public function __construct(
                private readonly bool $executeOk,
                private readonly mixed $fetchResult,
                private readonly string $code,
            ) {}

            /**
             * @param array<array-key, mixed>|null $params
             */
            public function execute(?array $params = null): bool
            {
                return $this->executeOk;
            }

            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
            {
                return $this->fetchResult;
            }

            public function errorCode(): string
            {
                return $this->code;
            }
        };
    }

    public function testAGenuineNoRowIsNullEmptyOrFalse(): void
    {
        $gateway = self::gateway(self::statement(true, false, '00000'));

        self::assertNull($gateway->fetchOne('SELECT 1', [], 'op'));
        self::assertSame([], $gateway->fetchAll('SELECT 1', [], 'op'));
        self::assertFalse($gateway->exists('SELECT 1', [], 'op'));
    }

    public function testARowIsReturnedAsIs(): void
    {
        $gateway = self::gateway(self::statement(true, ['id' => 1], '00000'));

        self::assertSame(['id' => 1], $gateway->fetchOne('SELECT 1', [], 'op'));
        self::assertTrue($gateway->exists('SELECT 1', [], 'op'));
    }

    public function testNonThrowingPrepareFailureIsAStorageExceptionNotAMiss(): void
    {
        $gateway = self::gateway(null, true);

        foreach ([
            static fn() => $gateway->fetchOne('SELECT 1', [], 'scope.getByCode'),
            static fn() => $gateway->fetchAll('SELECT 1', [], 'scope.listAll'),
            static fn() => $gateway->exists('SELECT 1', [], 'domainScope.isAllowed'),
            static fn() => $gateway->write('DELETE FROM t', [], 'x.delete'),
            static fn() => $gateway->scalarInt('SELECT COUNT(*)', [], 'stats.count'),
        ] as $call) {
            try {
                $call();
                self::fail('a prepare failure must not look like a miss');
            } catch (I18nStorageException $e) {
                self::assertInstanceOf(I18nExceptionInterface::class, $e);
                self::assertStringContainsString(':prepare', $e->getMessage());
            }
        }
    }

    public function testNonThrowingExecuteFailureIsAStorageException(): void
    {
        $gateway = self::gateway(self::statement(false, false, '00000'));

        $this->expectException(I18nStorageException::class);
        $this->expectExceptionMessage('translation.upsert:execute');
        $gateway->write('INSERT ...', [], 'translation.upsert');
    }

    public function testAFetchFalseWithAnErrorCodeIsAStorageExceptionNotAnEmptyResult(): void
    {
        $gateway = self::gateway(self::statement(true, false, 'HY000'));

        foreach ([
            static fn() => $gateway->fetchOne('SELECT 1', [], 'op'),
            static fn() => $gateway->fetchAll('SELECT 1', [], 'op'),
            static fn() => $gateway->exists('SELECT 1', [], 'op'),
        ] as $call) {
            try {
                $call();
                self::fail('a fetch error must not look like "no row"');
            } catch (I18nStorageException $e) {
                self::assertStringContainsString(':fetch', $e->getMessage());
            }
        }
    }

    public function testAScalarThatIsNotANumberIsAStorageException(): void
    {
        $stmt = new class extends PDOStatement {
            /**
             * @param array<array-key, mixed>|null $params
             */
            public function execute(?array $params = null): bool
            {
                return true;
            }

            public function fetchColumn(int $column = 0): mixed
            {
                return false;
            }
        };

        $this->expectException(I18nStorageException::class);
        self::gateway($stmt)->scalarInt('SELECT COUNT(*)', [], 'stats.count');
    }

    public function testOnlyTheMysqlDuplicateKeyDriverCodeIsADuplicate(): void
    {
        $make = static function (?array $errorInfo): PDOException {
            $e = new PDOException('x');
            $e->errorInfo = $errorInfo;

            return $e;
        };

        self::assertTrue(PdoGateway::isDuplicateKey($make(['23000', 1062, 'Duplicate entry'])));
        // SQLSTATE 23000 is a broad integrity class: FK (1452), NOT NULL (1048)... are NOT duplicates
        self::assertFalse(PdoGateway::isDuplicateKey($make(['23000', 1452, 'FK'])));
        self::assertFalse(PdoGateway::isDuplicateKey($make(['23000', 1048, 'null'])));
        self::assertFalse(PdoGateway::isDuplicateKey($make(['42S02', 1146, 'no table'])));
        self::assertFalse(PdoGateway::isDuplicateKey($make(null)));
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function controlFailures(): iterable
    {
        yield 'false BEGIN' => [true, false];
        yield 'thrown BEGIN' => [true, true];
        yield 'false COMMIT' => [false, false];
        yield 'thrown COMMIT' => [false, true];
    }

    #[DataProvider('controlFailures')]
    public function testStoredChangePreservesBeginAndCommitFailures(bool $beginFails, bool $throws): void
    {
        $pdo = $this->createMock(PDO::class);
        $driverFailure = new PDOException('Driver control failure');
        $pdo->expects(self::exactly($beginFails ? 1 : 2))
            ->method('inTransaction')
            ->willReturn(false, true);
        $begin = $pdo->expects(self::once())->method('beginTransaction');

        if ($beginFails) {
            $pdo->expects(self::never())->method('prepare');
            $pdo->expects(self::never())->method('commit');
            $pdo->expects(self::never())->method('rollBack');
            $control = $begin;
        } else {
            $begin->willReturn(true);
            $pdo->expects(self::exactly(3))->method('prepare')->willReturn(
                self::statement(true, ['value' => 'before'], '00000'),
                $this->successfulWrite(),
                self::statement(true, ['value' => 'after'], '00000'),
            );
            $pdo->expects(self::once())->method('rollBack')->willReturn(true);
            $control = $pdo->expects(self::once())->method('commit');
        }

        if ($throws) {
            $control->willThrowException($driverFailure);
        } else {
            $control->willReturn(false);
        }

        try {
            $this->checkStoredChange($pdo);
            self::fail('A failed transaction must never return a mutation result.');
        } catch (PDOException $failure) {
            self::assertTrue($throws);
            self::assertSame($driverFailure, $failure);
        } catch (I18nStorageException $failure) {
            self::assertFalse($throws);
            self::assertStringContainsString('key.updateDescription:transaction', $failure->getMessage());
            $cause = $failure->getPrevious();
            self::assertInstanceOf(TransactionExecutionException::class, $cause);
            self::assertStringContainsString($beginFails ? 'beginTransaction()' : 'commit()', $cause->getMessage());
        }
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function readFailures(): iterable
    {
        yield 'owned, thrown fetch' => [false, true];
        yield 'owned, reported fetch failure' => [false, false];
        yield 'Host, thrown fetch' => [true, true];
        yield 'Host, reported fetch failure' => [true, false];
    }

    #[DataProvider('readFailures')]
    public function testStoredChangePropagatesFailedReadAfterWriting(bool $hostOwnsTransaction, bool $throws): void
    {
        $driverFailure = new PDOException('Read after update failed');
        $after = $this->createMock(PDOStatement::class);
        $after->expects(self::once())->method('execute')->with(['id' => 1])->willReturn(true);
        $fetch = $after->expects(self::once())->method('fetch')->with(PDO::FETCH_ASSOC);
        if ($throws) {
            $fetch->willThrowException($driverFailure);
        } else {
            $fetch->willReturn(false);
            $after->method('errorCode')->willReturn('HY000');
        }

        $pdo = $this->createMock(PDO::class);
        if ($hostOwnsTransaction) {
            $pdo->expects(self::once())->method('inTransaction')->willReturn(true);
            $pdo->expects(self::never())->method('beginTransaction');
            $pdo->expects(self::never())->method('rollBack');
        } else {
            $pdo->expects(self::exactly(2))->method('inTransaction')->willReturn(false, true);
            $pdo->expects(self::once())->method('beginTransaction')->willReturn(true);
            $pdo->expects(self::once())->method('rollBack')->willThrowException(new PDOException('Rollback failed'));
        }
        $pdo->expects(self::never())->method('commit');
        $pdo->expects(self::exactly(3))->method('prepare')->willReturn(
            self::statement(true, ['value' => 'before'], '00000'),
            $this->successfulWrite(),
            $after,
        );

        try {
            $this->checkStoredChange($pdo);
            self::fail('A failed read after an UPDATE must never return a mutation result.');
        } catch (PDOException $failure) {
            self::assertTrue($throws);
            self::assertSame($driverFailure, $failure);
        } catch (I18nStorageException $failure) {
            self::assertFalse($throws);
            self::assertStringContainsString('key.updateDescription:after:fetch', $failure->getMessage());
            self::assertNull($failure->getPrevious());
        }
    }

    private function successfulWrite(): PDOStatement
    {
        $write = $this->createMock(PDOStatement::class);
        $write->expects(self::once())->method('execute')->with(['id' => 1, 'value' => 'after'])->willReturn(true);
        $write->method('rowCount')->willReturn(1);

        return $write;
    }

    private function checkStoredChange(PDO $pdo): bool
    {
        return (new PdoGateway($pdo))->writeAndCheckStoredChange(
            self::UPDATE,
            ['id' => 1, 'value' => 'after'],
            self::LOCKED_READ,
            1,
            'key.updateDescription',
        );
    }
}
