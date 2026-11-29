<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Integration;

use Maatify\I18n\Exception\I18nStorageException;
use Maatify\I18n\Repository\Mysql\MysqlDomainRepository;
use Maatify\I18n\Repository\Mysql\MysqlScopeRepository;
use Maatify\I18n\Tests\Support\MysqlIntegrationTestCase;
use Maatify\I18n\Tests\Support\MysqlTestEnvironment;
use Maatify\I18n\Tests\Support\OrderingSettlementProbePdo;
use Maatify\PhpPersistence\Transaction\Exception\TransactionExecutionException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class OrderingSettlementTest extends MysqlIntegrationTestCase
{
    /** @return iterable<string, array{bool, string, string|null, bool}> */
    public static function savepointFailures(): iterable
    {
        foreach (['scope' => false, 'domain' => true] as $kind => $domain) {
            $modes = [
                'ROLLBACK TO SAVEPOINT' => [null, 'rollback'],
                'RELEASE SAVEPOINT' => [null, 'commit', 'rollback'],
            ];
            foreach ($modes as $control => $hostDecisions) {
                foreach ($hostDecisions as $hostDecision) {
                    foreach (['false' => false, 'throw' => true] as $outcome => $throws) {
                        $mode = $hostDecision === null ? 'owned' : 'host ' . $hostDecision;
                        yield "$kind / $control / $mode / $outcome" => [$domain, $control, $hostDecision, $throws];
                    }
                }
            }
        }
    }

    #[DataProvider('savepointFailures')]
    public function testFailedMoveSettlementPreservesTheFailureAndTransactionOwner(
        bool $domain,
        string $control,
        ?string $hostDecision,
        bool $throws,
    ): void {
        $observer = $this->pdo();
        $table = $this->seedOrdering($domain);
        $target = $this->scalarInt("SELECT id FROM $table WHERE code = 'z'");

        $driverFailure = $throws ? new PDOException('Injected savepoint control failure') : null;
        $pdo = $this->probe($control, $driverFailure);
        $repository = $domain ? new MysqlDomainRepository($pdo) : new MysqlScopeRepository($pdo);

        $this->keepTargetPosition($table);
        try {
            if ($hostDecision !== null) {
                self::assertTrue($pdo->beginTransaction());
                $pdo->exec("UPDATE $table SET is_active = 0 WHERE code = 'x'");
            }
            $pdo->events = [];

            try {
                $repository->moveToPosition($target, 1);
                self::fail('Unconfirmed savepoint settlement must fail before reporting a move result.');
            } catch (I18nStorageException|PDOException $failure) {
                if ($driverFailure !== null) {
                    self::assertSame($driverFailure, $failure);
                } else {
                    self::assertInstanceOf(I18nStorageException::class, $failure);
                    self::assertInstanceOf(TransactionExecutionException::class, $failure->getPrevious());
                }
            }

            $controls = ['SAVEPOINT', 'ROLLBACK TO SAVEPOINT'];
            if ($control === 'RELEASE SAVEPOINT') {
                $controls[] = 'RELEASE SAVEPOINT';
            }
            if ($hostDecision === null) {
                array_unshift($controls, 'BEGIN');
                $controls[] = 'ROLLBACK';
            }

            self::assertSame($controls, $pdo->events);
            self::assertSame($hostDecision !== null, $pdo->inTransaction());
            self::assertSame(1, $this->scalarInt("SELECT is_active FROM $table WHERE code = 'x'"));

            if ($hostDecision !== null) {
                // Only the test Host resolves the fault. The injected failure did not drop its session.
                $priorWork = $pdo->query("SELECT is_active FROM $table WHERE code = 'x'");
                self::assertNotFalse($priorWork);
                self::assertSame(0, $priorWork->fetchColumn());
                self::assertTrue($hostDecision === 'commit' ? $pdo->commit() : $pdo->rollBack());
            }

            self::assertSame($hostDecision === 'commit' ? 0 : 1, $this->scalarInt("SELECT is_active FROM $table WHERE code = 'x'"));
            $positions = $observer->query("SELECT sort_order FROM $table WHERE code IN ('x', 'y', 'z') ORDER BY code");
            self::assertNotFalse($positions);
            self::assertSame([1, 2, 3], $positions->fetchAll(PDO::FETCH_COLUMN));
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $observer->exec('DROP TRIGGER keep_ordering_target');
        }
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function moveOwners(): iterable
    {
        yield 'scope owned' => [false, false];
        yield 'scope host' => [false, true];
        yield 'domain owned' => [true, false];
        yield 'domain host' => [true, true];
    }

    #[DataProvider('moveOwners')]
    public function testMoveDistinguishesAbsentAndUnchangedTargets(bool $domain, bool $host): void
    {
        $table = $this->seedOrdering($domain);
        $source = $this->scalarInt("SELECT id FROM $table WHERE code = 'x'");
        $target = $this->scalarInt("SELECT id FROM $table WHERE code = 'z'");
        $pdo = $this->probe('', null);
        $repository = $domain ? new MysqlDomainRepository($pdo) : new MysqlScopeRepository($pdo);

        $this->keepTargetPosition($table);
        try {
            if ($host) {
                self::assertTrue($pdo->beginTransaction());
            }

            self::assertFalse($repository->moveToPosition(1_000_000_000, 1));
            self::assertTrue($repository->moveToPosition($target, 3));
            self::assertTrue($repository->moveToPosition($source, 2));

            try {
                $repository->moveToPosition($target, 1);
                self::fail('A settled zero-row move with an existing target is a storage failure.');
            } catch (I18nStorageException $failure) {
                self::assertNull($failure->getPrevious());
            }

            self::assertSame($host, $pdo->inTransaction());
            $positions = $pdo->query("SELECT sort_order FROM $table WHERE code IN ('x', 'y', 'z') ORDER BY code");
            self::assertNotFalse($positions);
            self::assertSame([2, 1, 3], $positions->fetchAll(PDO::FETCH_COLUMN));
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->pdo()->exec('DROP TRIGGER keep_ordering_target');
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function outerRunnerFailures(): iterable
    {
        yield 'begin false' => ['BEGIN', false];
        yield 'begin throws' => ['BEGIN', true];
        yield 'commit false' => ['COMMIT', false];
        yield 'commit throws' => ['COMMIT', true];
    }

    #[DataProvider('outerRunnerFailures')]
    public function testOuterRunnerFailureRetainsTheRunnerContract(string $control, bool $throws): void
    {
        $observer = $this->pdo();
        $observer->exec("UPDATE maa_i18n_scopes SET sort_order = 1 WHERE code = 'ct'");
        $observer->exec("INSERT INTO maa_i18n_scopes (code, name, sort_order) VALUES ('last', 'Last', 2)");
        $target = $this->scalarInt("SELECT id FROM maa_i18n_scopes WHERE code = 'last'");

        $driverFailure = $throws ? new PDOException('Injected outer transaction failure') : null;
        $pdo = $this->probe($control, $driverFailure);

        try {
            (new MysqlScopeRepository($pdo))->moveToPosition($target, 1);
            self::fail('The outer transaction runner must report the original control failure.');
        } catch (TransactionExecutionException|PDOException $failure) {
            if ($driverFailure !== null) {
                self::assertSame($driverFailure, $failure);
            } else {
                self::assertInstanceOf(TransactionExecutionException::class, $failure);
            }
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }

        $controls = $control === 'BEGIN'
            ? ['BEGIN']
            : ['BEGIN', 'SAVEPOINT', 'RELEASE SAVEPOINT', 'COMMIT', 'ROLLBACK'];
        self::assertSame($controls, $pdo->events);
        self::assertSame(2, $this->scalarInt("SELECT sort_order FROM maa_i18n_scopes WHERE id = $target"));
    }

    private function seedOrdering(bool $domain): string
    {
        $table = $domain ? 'maa_i18n_domains' : 'maa_i18n_scopes';
        $this->pdo()->exec("INSERT INTO $table (code, name, sort_order) VALUES ('x', 'X', 1), ('y', 'Y', 2), ('z', 'Z', 3)");

        return $table;
    }

    /** Force zero changed rows at the target after the range shifts have executed. */
    private function keepTargetPosition(string $table): void
    {
        $this->pdo()->exec(
            "CREATE TRIGGER keep_ordering_target BEFORE UPDATE ON $table FOR EACH ROW
             SET NEW.sort_order = IF(OLD.code = 'z', OLD.sort_order, NEW.sort_order)",
        );
    }

    private function probe(string $control, ?PDOException $failure): OrderingSettlementProbePdo
    {
        $credentials = MysqlTestEnvironment::credentials();
        self::assertNotNull($credentials);
        $pdo = new OrderingSettlementProbePdo($credentials, $control, $failure);
        $pdo->exec('USE `' . self::schemaName() . '`');

        return $pdo;
    }
}
