<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use Maatify\I18n\Exception\I18nStorageException;
use Maatify\I18n\Repository\Mysql\PdoGateway;
use PDO;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Generated ID validation, which must not need the undeclared ctype extension. */
final class PdoGatewayGeneratedIdTest extends TestCase
{
    /** Reads the source, so the result does not depend on whether ctype is loaded. */
    public function testGatewayDoesNotReferToCtypeFunctions(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Repository/Mysql/PdoGateway.php');
        self::assertIsString($source);

        $references = [];
        foreach (PhpToken::tokenize($source) as $token) {
            if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && preg_match('/^\\\\?ctype_/i', $token->text) === 1) {
                $references[] = $token->text;
            }
        }

        self::assertSame([], $references, 'composer.json does not require ext-ctype');
    }

    #[DataProvider('acceptedIds')]
    public function testAcceptsPositiveDecimalIds(string $generated, int $expected): void
    {
        self::assertSame($expected, $this->gateway($generated)->lastInsertId('fixture'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function acceptedIds(): iterable
    {
        yield 'smallest' => ['1', 1];
        yield 'leading zeros' => ['007', 7];
        yield 'largest PHP integer' => [(string) PHP_INT_MAX, PHP_INT_MAX];
    }

    #[DataProvider('rejectedIds')]
    public function testRejectsOtherIds(string|false $generated): void
    {
        $this->expectException(I18nStorageException::class);
        $this->expectExceptionMessage('fixture:lastInsertId');

        $this->gateway($generated)->lastInsertId('fixture');
    }

    /** @return iterable<string, array{string|false}> */
    public static function rejectedIds(): iterable
    {
        yield 'unavailable' => [false];
        yield 'empty' => [''];
        yield 'zero' => ['0'];
        yield 'zeros only' => ['000'];
        yield 'negative' => ['-1'];
        yield 'signed' => ['+1'];
        yield 'fraction' => ['1.0'];
        yield 'leading space' => [' 1'];
        yield 'trailing newline' => ["1\n"];
        yield 'letters' => ['1a'];
        yield 'non-ASCII digit' => ["\u{0661}"];
        yield 'above the PHP range' => [PHP_INT_MAX . '0'];
    }

    private function gateway(string|false $generated): PdoGateway
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('lastInsertId')->willReturn($generated);

        return new PdoGateway($pdo);
    }
}
