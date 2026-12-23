<?php

/**
 * Retained Release Artifact Verification (RAV) evidence for one exact target and SHA.
 *
 *   create <target> <sha> <git-artifact> <composer-artifact>
 *       Print the evidence. RAV calls it only after every mechanical check has passed.
 *   accept <evidence-file> <record-url> <RP-ID=pass|fail>...
 *       Print the evidence with the Lead's semantic verdicts. The Lead makes the judgment;
 *       this command only records it and binds it to the verified content.
 *   verify <evidence-file> <target> <sha> <git-artifact>
 *       Check that accepted evidence is complete and describes this artifact.
 *
 * Artifacts are extracted directories. Content hashes cover every path and its bytes, so the
 * same commit always gives the same evidence. Composer puts build times in its tar file, so
 * a hash of the container would change on every build.
 */

declare(strict_types=1);

const PACKAGE = 'maatify/php-i18n';

// The minimum proof components of CI Workflow Standard section 2.5.1.
const MECHANICAL = [
    'RP-MANIFEST', 'RP-FILES', 'RP-DIST', 'RP-CL-STRUCT', 'RP-ID-TARGET', 'RP-INSTALL', 'RP-SEC-LIFECYCLE',
];
const SEMANTIC = [
    'RP-ID-TARGET', 'RP-INSTALL', 'RP-SEC-LIFECYCLE', 'RP-NO-FALSE-PUB', 'RP-TIME-SCOPE', 'RP-CL-SEMANTIC',
];
const RELEASE_FILES = [
    'composer.json', 'LICENSE', 'README.md', 'CHANGELOG.md', 'SECURITY.md', 'llms.txt', 'I18N_PACKAGE_REFERENCE.md',
    'docs/guides/USAGE_GUIDE.md', 'schema/schema.i18n.sql', 'schema/translation-key-preview.sql',
    'schema/migrations/2026-11-18-exact-language-writes.sql',
];

$fail = static function (string $message): never {
    fwrite(STDERR, "[release-evidence] $message\n");
    exit(1);
};

$encode = static fn(array $evidence): string => json_encode(
    $evidence,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
) . "\n";

/** Bind an acceptance to everything that RAV recorded. */
$fingerprint = static function (array $evidence) use ($encode): string {
    unset($evidence['acceptance']);

    return hash('sha256', $encode($evidence));
};

$content = static function (string $directory) use ($fail): array {
    if (!is_dir($directory)) {
        $fail('Artifact directory does not exist: ' . $directory);
    }
    $hashes = [];
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );
    /** @var SplFileInfo $file */
    foreach ($files as $file) {
        $path = substr($file->getPathname(), strlen($directory) + 1);
        if ($file->isLink() || !$file->isFile()) {
            $fail('Artifact contains a path that is not a regular file: ' . $path);
        }
        $hashes[$path] = (string) hash_file('sha256', $file->getPathname());
    }
    ksort($hashes, SORT_STRING);
    $listing = '';
    foreach ($hashes as $path => $hash) {
        $listing .= $hash . '  ' . $path . "\n";
    }
    $release = [];
    foreach (RELEASE_FILES as $path) {
        $release[$path] = $hashes[$path] ?? $fail('Artifact is missing ' . $path);
    }

    return ['files' => count($hashes), 'content_sha256' => hash('sha256', $listing), 'release_files' => $release];
};

$read = static function (string $file) use ($fail): array {
    $evidence = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

    return is_array($evidence) ? $evidence : $fail('Evidence file is missing or is not a JSON object: ' . $file);
};

$command = $argv[1] ?? '';
$arguments = array_slice($argv, 2);

if ($command === 'create' && count($arguments) === 4) {
    [$target, $sha, $git, $composer] = $arguments;
    echo $encode([
        'package' => PACKAGE,
        'target' => $target,
        'sha' => $sha,
        'mechanical' => array_fill_keys(MECHANICAL, 'pass'),
        'archives' => ['git' => $content($git), 'composer' => $content($composer)],
        'acceptance' => null,
    ]);
    exit(0);
}

if ($command === 'accept' && count($arguments) >= 2) {
    $evidence = $read($arguments[0]);
    if (!str_starts_with($arguments[1], 'https://')) {
        $fail('The acceptance record must be an https URL');
    }
    $verdicts = [];
    foreach (array_slice($arguments, 2) as $argument) {
        [$obligation, $verdict] = array_pad(explode('=', $argument, 2), 2, '');
        if (!in_array($obligation, SEMANTIC, true) || !in_array($verdict, ['pass', 'fail'], true)
            || isset($verdicts[$obligation])) {
            $fail('Expected one pass or fail verdict for a semantic obligation: ' . $argument);
        }
        $verdicts[$obligation] = $verdict;
    }
    $missing = array_diff(SEMANTIC, array_keys($verdicts));
    if ($missing !== []) {
        $fail('Missing semantic verdicts: ' . implode(', ', $missing));
    }
    $evidence['acceptance'] = [
        'record' => $arguments[1],
        'evidence_sha256' => $fingerprint($evidence),
        'semantic' => $verdicts,
    ];
    echo $encode($evidence);
    exit(0);
}

if ($command === 'verify' && count($arguments) === 4) {
    [$file, $target, $sha, $git] = $arguments;
    $evidence = $read($file);
    foreach (['package' => PACKAGE, 'target' => $target, 'sha' => $sha] as $field => $expected) {
        if (($evidence[$field] ?? null) !== $expected) {
            $fail("Evidence $field does not match $expected");
        }
    }
    foreach (MECHANICAL as $obligation) {
        if (($evidence['mechanical'][$obligation] ?? null) !== 'pass') {
            $fail("Evidence has no passing mechanical result for $obligation");
        }
    }
    foreach (['git', 'composer'] as $archive) {
        $recorded = $evidence['archives'][$archive] ?? null;
        if (!is_array($recorded) || preg_match('/^[0-9a-f]{64}$/D', (string) ($recorded['content_sha256'] ?? '')) !== 1
            || array_keys((array) ($recorded['release_files'] ?? [])) !== RELEASE_FILES) {
            $fail("Evidence for the $archive archive is incomplete");
        }
    }
    $acceptance = $evidence['acceptance'] ?? null;
    if (!is_array($acceptance) || !str_starts_with((string) ($acceptance['record'] ?? ''), 'https://')) {
        $fail('Evidence has no Lead acceptance');
    }
    if (($acceptance['evidence_sha256'] ?? null) !== $fingerprint($evidence)) {
        $fail('The Lead acceptance does not match the recorded evidence');
    }
    foreach (SEMANTIC as $obligation) {
        if (($acceptance['semantic'][$obligation] ?? null) !== 'pass') {
            $fail("Evidence has no passing Lead verdict for $obligation");
        }
    }
    if ($evidence['archives']['git'] !== $content($git)) {
        $fail('Artifact content differs from the qualified Git archive');
    }
    echo "[release-evidence] Accepted evidence matches $target at $sha: {$acceptance['record']}\n";
    exit(0);
}

fwrite(STDERR, "Usage: php release-evidence.php <create|accept|verify> <arguments>\n");
exit(2);
