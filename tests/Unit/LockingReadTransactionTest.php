<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use LogicException;
use Maatify\I18n\Enum\LockModeEnum;
use Maatify\I18n\Repository\Mysql\MysqlDomainRepository;
use Maatify\I18n\Repository\Mysql\MysqlDomainScopeRepository;
use Maatify\I18n\Repository\Mysql\MysqlScopeRepository;
use Maatify\I18n\Repository\Mysql\MysqlTranslationKeyRepository;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A lock taken outside a transaction is released at once, so the repositories refuse it before any SQL. */
final class LockingReadTransactionTest extends TestCase
{
    /** @param callable(PDO, LockModeEnum): mixed $read */
    #[DataProvider('lockingReads')]
    public function testLockingReadsRequireAnActiveTransaction(callable $read): void
    {
        foreach ([LockModeEnum::SHARE, LockModeEnum::UPDATE] as $lock) {
            $pdo = $this->createMock(PDO::class);
            $pdo->method('inTransaction')->willReturn(false);
            $pdo->expects(self::never())->method('prepare');

            try {
                $read($pdo, $lock);
                self::fail('A locking read must require an active transaction.');
            } catch (LogicException $failure) {
                self::assertSame('A locking read requires an active transaction.', $failure->getMessage());
            }
        }
    }

    /** @return iterable<string, array{callable(PDO, LockModeEnum): mixed}> */
    public static function lockingReads(): iterable
    {
        yield 'scope by code' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlScopeRepository($pdo))->getByCode('ct', $lock)];
        yield 'scope by id' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlScopeRepository($pdo))->getById(1, $lock)];
        yield 'domain by code' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlDomainRepository($pdo))->getByCode('home', $lock)];
        yield 'domain by id' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlDomainRepository($pdo))->getById(1, $lock)];
        yield 'assignment' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlDomainScopeRepository($pdo))->isDomainAllowedForScope('ct', 'home', $lock)];
        yield 'scope usage' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlDomainScopeRepository($pdo))->hasDomainsForScope('ct', $lock)];
        yield 'domain usage' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlDomainScopeRepository($pdo))->hasScopesForDomain('home', $lock)];
        yield 'key by id' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlTranslationKeyRepository($pdo))->getById(1, $lock)];
        yield 'key usage of a scope' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlTranslationKeyRepository($pdo))->existsForScope('ct', $lock)];
        yield 'key usage of a domain' => [static fn(PDO $pdo, LockModeEnum $lock): mixed => (new MysqlTranslationKeyRepository($pdo))->existsForDomain('home', $lock)];
    }
}
