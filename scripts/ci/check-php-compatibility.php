<?php

/**
 * Two separate PHP checks. Neither carries a security policy: the project that runs the
 * package selects and patches its interpreter.
 *
 *   constraint                  Composer's technical range in composer.json, proven with
 *                               platform simulations.
 *   runtime [minor]             The interpreter running this script must be a Stable release of
 *                               the expected minor. Run it before package checks.
 *   assess <minor> <version>    The same verdict for a given version string. It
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

    if (preg_match('/^' . preg_quote($minor, '/') . '\.\d+$/D', $version) !== 1) {
        $fail("outcome=FAIL php=$version is not a Stable PHP $minor release");
    }

    fwrite(STDOUT, "[i18n-php] outcome=PASS php=$version is a Stable PHP $minor release\n");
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
