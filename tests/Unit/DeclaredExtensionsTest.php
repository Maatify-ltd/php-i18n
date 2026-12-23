<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use FilesystemIterator;
use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionFunction;
use SplFileInfo;

/** Every PHP extension that the runtime source uses is always built in or declared in composer.json. */
final class DeclaredExtensionsTest extends TestCase
{
    /** Extensions that no PHP 8.4 or later build can disable. */
    private const ALWAYS_AVAILABLE = ['core', 'date', 'hash', 'json', 'pcre', 'random', 'reflection', 'spl', 'standard'];

    public function testRuntimeSourceUsesOnlyDeclaredExtensions(): void
    {
        $root = dirname(__DIR__, 2);
        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true);
        self::assertIsArray($composer);
        self::assertIsArray($composer['require']);

        $used = [];
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            self::assertInstanceOf(SplFileInfo::class, $file);
            foreach ($this->extensionsOf((string) file_get_contents($file->getPathname())) as $extension => $symbol) {
                $used[$extension] = $symbol . ' in ' . $file->getFilename();
            }
        }

        self::assertArrayHasKey('mbstring', $used);
        self::assertArrayHasKey('pdo', $used);
        foreach ($used as $extension => $evidence) {
            if (!in_array($extension, self::ALWAYS_AVAILABLE, true)) {
                self::assertArrayHasKey('ext-' . $extension, $composer['require'], $evidence);
            }
        }
    }

    public function testDetectsAnUndeclaredExtensionFunction(): void
    {
        self::assertSame(['ctype' => 'ctype_digit'], $this->extensionsOf('<?php return ctype_digit("1");'));
        self::assertSame([], $this->extensionsOf('<?php $row->ctype_digit("1"); Row::ctype_digit("1");'));
    }

    /** @return array<string, string> lowercase extension name and one symbol that needs it */
    private function extensionsOf(string $source): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            static fn(PhpToken $token): bool => !$token->isIgnorable(),
        ));
        $used = [];
        foreach ($tokens as $index => $token) {
            if (!$token->is([T_STRING, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }

            $name = ltrim($token->text, '\\');
            $previous = $tokens[$index - 1] ?? null;
            if ($previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION]) === true) {
                continue;
            }

            $extension = false;
            if (($tokens[$index + 1]->text ?? '') === '(' && function_exists($name)) {
                $extension = (new ReflectionFunction($name))->getExtensionName();
            } elseif (class_exists($name, false) || interface_exists($name, false)) {
                $extension = (new ReflectionClass($name))->getExtensionName();
            }

            if (is_string($extension) && $extension !== '') {
                $used[strtolower($extension)] = $name;
            }
        }

        return $used;
    }
}
