<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The CI interpreter gate accepts only a Stable release of the expected PHP minor.
 */
final class PhpInterpreterGateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function interpreters(): iterable
    {
        yield 'first patch of a minor' => ['8.4', '8.4.0', true];
        yield 'later patch' => ['8.6', '8.6.12', true];
        yield 'prerelease' => ['8.6', '8.6.2RC1', false];
        yield 'development build' => ['8.6', '8.6.2-dev', false];
        yield 'another minor' => ['8.4', '8.5.13', false];
        yield 'undetermined version' => ['8.4', '', false];
    }

    #[DataProvider('interpreters')]
    public function testOnlyAStableReleaseOfTheExpectedMinorPasses(string $minor, string $version, bool $accepted): void
    {
        $command = [PHP_BINARY, dirname(__DIR__, 2) . '/scripts/ci/check-php-compatibility.php', 'assess', $minor, $version];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output, $status);
        $verdict = implode("\n", $output);

        self::assertSame($accepted ? 0 : 1, $status, $verdict);
        self::assertStringContainsString(($accepted ? 'outcome=PASS' : 'outcome=FAIL') . ' php=' . $version, $verdict);
    }
}
