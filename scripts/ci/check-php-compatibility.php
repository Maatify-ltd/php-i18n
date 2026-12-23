<?php

/**
 * Two separate PHP contracts:
 *
 *   constraint                  Composer's technical range in composer.json, proven with
 *                               platform simulations. It carries no security policy.
 *   runtime [minor]             The interpreter running this script against the pinned
 *                               PHP Runtime Security Standard. Run it before package checks.
 *   assess <minor> <version>    The same security verdict for a given version string. It
 *                               exists for regression tests and never qualifies a job.
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);

$fail = static function (string $message): never {
    fwrite(STDERR, "[i18n-php] $message\n");
    exit(1);
};

$mode = $argv[1] ?? '';
if ($mode === 'runtime' || $mode === 'assess') {
    if ($mode === 'assess' && count($argv) !== 4) {
        $fail('Usage: check-php-compatibility.php assess <minor> <version>');
    }
    $minor = $argv[2] ?? PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $version = $mode === 'assess' ? $argv[3] : PHP_VERSION;

    // The pinned Standard owns the floors, so a Standards Upgrade moves this gate with it.
    $standards = $root . '/docs/php-engineering-standards/';
    $standard = (string) file_get_contents($standards . 'standards/php/PHP_RUNTIME_SECURITY_STANDARD.md');
    $manifest = (string) file_get_contents($standards . 'STANDARDS_MANIFEST.md');
    if (preg_match('/^- \*\*Standard Version:\*\* `([^`]+)`$/m', $standard, $policyVersion) !== 1
        || preg_match('/Adoption Commit[^\n]*?\b([0-9a-f]{40})\b/', $manifest, $snapshot) !== 1
        || preg_match_all('/^\| (\d+\.\d+) \| (\d+\.\d+\.\d+) \|/m', $standard, $rows) < 1
    ) {
        $fail('outcome=FAIL The pinned PHP security policy cannot be read');
    }
    $floors = array_combine($rows[1], $rows[2]);
    $policy = "policy=std-php-runtime-security@{$policyVersion[1]} snapshot={$snapshot[1]}";

    // Official branch evidence for a Stable minor without a canonical floor. A record never
    // overrides a floor. Verify it again when the pinned policy version changes.
    $evidence = [
        '8.6' => [
            'from' => '8.6.1',
            'policy' => '1.0.0',
            'source' => 'https://www.php.net/releases/index.php?json&version=8.6.1 (security release, 17 Dec 2026)',
        ],
    ];

    if (preg_match('/^' . preg_quote($minor, '/') . '\.\d+$/D', $version) !== 1) {
        $fail("outcome=FAIL php=$version is not a Stable PHP $minor release; $policy");
    }
    if (isset($floors[$minor])) {
        $minimum = $floors[$minor];
        $basis = "floor=$minimum";
    } elseif (isset($evidence[$minor]) && $evidence[$minor]['policy'] === $policyVersion[1]) {
        $minimum = $evidence[$minor]['from'];
        $basis = "official-evidence=$minimum source={$evidence[$minor]['source']}";
    } else {
        $fail("outcome=FAIL php=$version has neither a canonical floor nor current official evidence; $policy");
    }
    if (version_compare($version, $minimum, '<')) {
        $fail("outcome=FAIL php=$version is below $basis; $policy");
    }

    fwrite(STDOUT, "[i18n-php] outcome=PASS php=$version $basis; $policy\n");
    exit(0);
}

if ($mode !== 'constraint') {
    $fail('Expected constraint, runtime or assess verification.');
}

$manifest = json_decode((string) file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$constraint = $manifest['require']['php'] ?? null;
if (!is_string($constraint) || $constraint === '') {
    $fail('composer.json must declare a PHP constraint.');
}

// Technical boundaries only. The forward version is constraint evidence, not a support claim.
$minimum = '8.4.0';
$expectations = [
    '8.3.99' => false,
    $minimum => true,
    '8.5.0' => true,
    '8.6.0' => true,
    '8.99.0' => true,
    '9.0.0' => false,
];
if (($manifest['config']['platform']['php'] ?? null) !== $minimum) {
    $fail("config.platform.php must be the lowest admitted technical version $minimum.");
}

$directory = sys_get_temp_dir() . '/i18n-php-constraint-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) {
    $fail('Could not create the isolated Composer project.');
}

register_shutdown_function(static function () use ($directory): void {
    foreach (['composer.json', 'composer.lock', '.htaccess'] as $file) {
        if (is_file($directory . '/' . $file)) {
            unlink($directory . '/' . $file);
        }
    }
    rmdir($directory);
});

foreach ($expectations as $version => $expected) {
    $probe = [
        'name' => 'maatify/i18n-php-constraint-probe',
        'version' => '1.0.0',
        'require' => ['php' => $constraint],
        'config' => ['platform' => ['php' => $version]],
        'repositories' => [['packagist.org' => false]],
    ];
    $json = json_encode($probe, JSON_THROW_ON_ERROR);
    if (file_put_contents($directory . '/composer.json', $json) !== strlen($json)) {
        $fail('Could not write the Composer platform probe.');
    }

    $output = [];
    exec(
        'COMPOSER_DISABLE_NETWORK=1 COMPOSER_HOME=' . escapeshellarg($directory)
        . ' COMPOSER=' . escapeshellarg($directory . '/composer.json')
        . ' composer --no-cache --working-dir=' . escapeshellarg($directory)
        . ' update --dry-run --no-install --no-interaction --no-plugins --no-scripts --no-audit --no-progress 2>&1',
        $output,
        $status,
    );

    if ($status !== 0 && ($status !== 2 || !str_contains(implode("\n", $output), 'your php version'))) {
        $fail("Unexpected Composer failure for simulated PHP $version:\n" . implode("\n", $output));
    }

    if (($status === 0) !== $expected) {
        $wanted = $expected ? 'acceptance' : 'rejection';
        $fail("Expected $wanted for simulated PHP $version under $constraint.");
    }

    $result = $expected ? 'accepted' : 'rejected';
    fwrite(STDOUT, "[i18n-php] Composer $result simulated PHP $version\n");
}
