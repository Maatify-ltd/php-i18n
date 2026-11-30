<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use Maatify\I18n\Exception\I18nInvalidArgumentException;
use Maatify\I18n\Management\Service\I18nDomainManagementService;
use Maatify\I18n\Management\Service\I18nScopeManagementService;
use Maatify\I18n\Repository\DomainRepositoryInterface;
use Maatify\I18n\Repository\DomainScopeRepositoryInterface;
use Maatify\I18n\Repository\Mysql\MysqlDomainRepository;
use Maatify\I18n\Repository\Mysql\MysqlScopeRepository;
use Maatify\I18n\Repository\ScopeRepositoryInterface;
use Maatify\I18n\Repository\TranslationKeyRepositoryInterface;
use Maatify\PhpPersistence\Transaction\Repository\TransactionRunnerInterface;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A rejected scope or domain move never reaches storage: the Service calls no
 * repository or transaction runner, and the MySQL repository issues no PDO call.
 */
final class MoveInputValidationTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function invalidMoves(): iterable
    {
        yield 'zero position' => [7, 0, 'position'];
        yield 'negative position' => [7, -1, 'position'];
        yield 'zero id' => [0, 1, 'id'];
        yield 'negative id' => [-5, 1, 'id'];
        yield 'both invalid reports the id' => [0, 0, 'id'];
    }

    #[DataProvider('invalidMoves')]
    public function testServicesRejectTheMoveWithoutRepositoryOrTransactionAccess(int $id, int $position, string $field): void
    {
        $scopes = new I18nScopeManagementService(
            $this->untouchedRunner(),
            $this->untouchedRepository(ScopeRepositoryInterface::class),
            $this->createStub(DomainScopeRepositoryInterface::class),
            $this->createStub(TranslationKeyRepositoryInterface::class),
        );
        $domains = new I18nDomainManagementService(
            $this->untouchedRunner(),
            $this->untouchedRepository(DomainRepositoryInterface::class),
            $this->createStub(DomainScopeRepositoryInterface::class),
            $this->createStub(TranslationKeyRepositoryInterface::class),
        );

        $this->assertRejected(fn() => $scopes->moveToPosition($id, $position), $field);
        $this->assertRejected(fn() => $domains->moveToPosition($id, $position), $field);
    }

    #[DataProvider('invalidMoves')]
    public function testMysqlRepositoriesRejectTheMoveWithoutAnyPdoCall(int $id, int $position, string $field): void
    {
        $this->assertRejected(fn() => (new MysqlScopeRepository($this->untouchedPdo()))->moveToPosition($id, $position), $field);
        $this->assertRejected(fn() => (new MysqlDomainRepository($this->untouchedPdo()))->moveToPosition($id, $position), $field);
    }

    private function untouchedRunner(): TransactionRunnerInterface
    {
        $runner = $this->createMock(TransactionRunnerInterface::class);
        $runner->expects(self::never())->method('run');

        return $runner;
    }

    /**
     * @template T of ScopeRepositoryInterface|DomainRepositoryInterface
     * @param class-string<T> $contract
     * @return T
     */
    private function untouchedRepository(string $contract): ScopeRepositoryInterface|DomainRepositoryInterface
    {
        $repository = $this->createMock($contract);

        foreach (['moveToPosition', 'getById', 'lockOrderingScope', 'nextPosition'] as $method) {
            $repository->expects(self::never())->method($method);
        }

        return $repository;
    }

    private function untouchedPdo(): PDO
    {
        $pdo = $this->createMock(PDO::class);

        foreach (['prepare', 'exec', 'query', 'beginTransaction', 'commit', 'rollBack', 'inTransaction', 'lastInsertId'] as $method) {
            $pdo->expects(self::never())->method($method);
        }

        return $pdo;
    }

    private function assertRejected(callable $move, string $field): void
    {
        try {
            $move();
            self::fail('Expected the move to be rejected.');
        } catch (I18nInvalidArgumentException $failure) {
            self::assertSame(sprintf('I18n input "%s" must be a positive integer.', $field), $failure->getMessage());
        }
    }
}
