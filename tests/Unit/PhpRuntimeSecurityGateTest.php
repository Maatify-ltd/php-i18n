<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The CI interpreter gate follows the pinned security policy and fails closed.
 */
final class PhpRuntimeSecurityGateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool, string}>
     */
    public static function interpreters(): iterable
    {
        yield 'canonical 8.4 floor' => ['8.4', '8.4.28', true, 'floor=8.4.28'];
        yield 'below the 8.4 floor' => ['8.4', '8.4.27', false, 'is below floor=8.4.28'];
        yield 'canonical 8.5 floor' => ['8.5', '8.5.13', true, 'floor=8.5.13'];
        yield 'below the 8.5 floor' => ['8.5', '8.5.12', false, 'is below floor=8.5.13'];
        yield 'recorded 8.6 security release' => ['8.6', '8.6.1', true, 'official-evidence=8.6.1'];
        yield 'before the 8.6 security release' => ['8.6', '8.6.0', false, 'is below official-evidence=8.6.1'];
        yield 'prerelease' => ['8.6', '8.6.2RC1', false, 'is not a Stable PHP 8.6 release'];
        yield 'another minor' => ['8.4', '8.5.13', false, 'is not a Stable PHP 8.4 release'];
        yield 'minor without floor or evidence' => ['8.7', '8.7.0', false, 'neither a canonical floor'];
        yield 'end-of-life minor' => ['8.1', '8.1.34', false, 'neither a canonical floor'];
    }

    #[DataProvider('interpreters')]
    public function testVerdictFollowsThePinnedPolicy(string $minor, string $version, bool $accepted, string $reason): void
    {
        $command = [PHP_BINARY, dirname(__DIR__, 2) . '/scripts/ci/check-php-compatibility.php', 'assess', $minor, $version];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output, $status);
        $verdict = implode("\n", $output);

        self::assertSame($accepted ? 0 : 1, $status, $verdict);
        self::assertStringContainsString($accepted ? 'outcome=PASS' : 'outcome=FAIL', $verdict);
        self::assertStringContainsString('php=' . $version, $verdict);
        self::assertStringContainsString($reason, $verdict);
        self::assertMatchesRegularExpression('/policy=std-php-runtime-security@\S+ snapshot=[0-9a-f]{40}/', $verdict);
    }
}
