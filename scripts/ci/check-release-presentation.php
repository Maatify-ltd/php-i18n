<?php

/**
 * Validate the exact RC.3 presentation in a checkout or an extracted artifact.
 *
 * The checkout mode accepts the structure of a documented publication update.
 * External availability must be verified separately before applying that update.
 */

declare(strict_types=1);

$root = $argv[1] ?? '';
$mode = $argv[2] ?? '';
if (!is_dir($root) || !in_array($mode, ['checkout', 'qualified'], true) || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php check-release-presentation.php <root> <checkout|qualified>\n");
    exit(2);
}

$target = '1.0.0-rc.3';
$previous = '1.0.0-rc.2';
$dependency = '^1.1';
$packagist = 'https://packagist.org/packages/maatify/php-i18n#v';
$github = 'https://github.com/Maatify-ltd/php-i18n/releases/tag/v';
$documents = [];
foreach (['README.md', 'SECURITY.md', 'llms.txt', 'I18N_PACKAGE_REFERENCE.md', 'docs/guides/USAGE_GUIDE.md', 'CHANGELOG.md', 'composer.json'] as $path) {
    $file = $root . '/' . $path;
    if (!is_file($file) || ($content = file_get_contents($file)) === false) {
        fwrite(STDERR, '[i18n-release-docs] Missing required file: ' . $path . "\n");
        exit(1);
    }
    $documents[$path] = $content;
}

$errors = [];
$composer = json_decode($documents['composer.json'], true);
if (!is_array($composer) || ($composer['name'] ?? null) !== 'maatify/php-i18n'
    || ($composer['version'] ?? $target) !== $target
    || ($composer['require']['maatify/php-persistence'] ?? null) !== $dependency) {
    $errors[] = 'RP-MANIFEST composer.json: require the exact package identity, no other version and the Stable Persistence range ' . $dependency;
}

$changelog = $documents['CHANGELOG.md'];
$heading = preg_quote('## [' . $target . ']', '~');
$priorHeading = preg_quote('## [' . $previous . '] - 2026-11-14', '~');
preg_match_all('~^' . $heading . '(?=\h|$).*$~m', $changelog, $targetHeadings);
preg_match_all('~^\[' . preg_quote($target, '~') . '\]:.*$~m', $changelog, $releaseLinks);
$entry = $targetHeadings[0][0] ?? '';
$dated = preg_match('~^' . $heading . ' - (\d{4})-(\d{2})-(\d{2})$~D', $entry, $date) === 1
    && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
$published = $mode === 'checkout' && $dated;
$expectedLinks = $published ? ['[' . $target . ']: ' . $github . $target] : [];
if (count($targetHeadings[0]) !== 1
    || (!$published && $entry !== '## [' . $target . ']')
    || $releaseLinks[0] !== $expectedLinks
    || preg_match('~^## \[Unreleased\]\R\s*^' . preg_quote($entry, '~') . '\R'
        . '(.*?)^' . $priorHeading . '$~ms', $changelog, $targetChanges) !== 1
    || !str_contains($targetChanges[1], '`maatify/php-persistence:' . $dependency . '`')
    || !str_contains($changelog, '[' . $previous . ']: ' . $github . $previous)
    || !str_contains($changelog, $packagist . $previous)) {
    $errors[] = 'RP-CL-STRUCT CHANGELOG.md: require one exact RC.3 entry, correct release date and link state, Stable dependency and RC.2 history';
}

$candidateState = 'Release Candidate artifact `' . $target . '` was unpublished at preparation.';
$candidateSupport = 'No Published Stable release or Stable support line existed at preparation.';
$previousAtPreparation = 'At preparation, Release Candidate [`' . $previous . '`](' . $packagist . $previous
    . ') was available on Packagist.';
$liveState = 'Release Candidate [`' . $target . '`](' . $packagist . $target . ') is available on Packagist.';
$liveSupport = 'I18n has no Published Stable release or Stable support line.';
foreach (['README.md', 'SECURITY.md', 'llms.txt', 'I18N_PACKAGE_REFERENCE.md', 'docs/guides/USAGE_GUIDE.md'] as $path) {
    $content = $documents[$path];
    $claimsStableSupport = preg_match('/\b(?:is|now)\s+(?:a\s+)?supported Stable\b/i', $content) === 1
        || preg_match('/\bStable\s+support\s+is\s+(?:now\s+)?(?:available|active|enabled)\b/i', $content) === 1
        || preg_match('/\bI18n\s+(?:now\s+)?(?:has|offers|provides)\s+Stable\s+support\b/i', $content) === 1;
    if ($published) {
        if (!str_contains($content, $liveState) || !str_contains($content, $liveSupport)
            || str_contains($content, $candidateState) || $claimsStableSupport) {
            $errors[] = $path . ': show current availability of the exact RC and actual Stable support state';
        }

        continue;
    }

    if (!str_contains($content, $candidateState) || !str_contains($content, $candidateSupport)
        || ($path !== 'SECURITY.md' && !str_contains($content, $previousAtPreparation))
        || str_contains($content, $liveState)
        || preg_match('/\b(?:published|available)\s+Release Candidate\s+`' . preg_quote($target, '/') . '`/i', $content) === 1
        || $claimsStableSupport) {
        $errors[] = ($path === 'SECURITY.md' ? 'RP-SEC-LIFECYCLE ' : 'RP-ID-TARGET ') . $path . ': keep exact artifact identity, prior RC availability and support scoped to preparation';
    }
}

$install = 'composer require maatify/php-i18n:' . $target . '@RC';
$resolutionCondition = 'resolves once `' . $target . '` is published on Packagist.';
// Composer accepts global flags before the command. The working directory can also take a separate value.
$workingDirectory = '(?:--working-dir|-d)(?:=|\h+)(?:"[^"\r\n`]+"|\x27[^\x27\r\n`]+\x27|[^\s`]+)';
$globalOption = '(?:' . $workingDirectory . '|--[\w-]+(?:=[^\s`]+)?|-[a-z]+)';
$requireCommand = '~(?<![\w.-])composer\h+(?:' . $globalOption
    . '\h+)*require\h+(?=[^\r\n`]*\bmaatify/php-i18n(?![\w.-]))~i';

foreach (['README.md', 'docs/guides/USAGE_GUIDE.md'] as $path) {
    preg_match_all('~^[ \t]*composer require[^\r\n]*\bmaatify/php-i18n[^\r\n]*$~m', $documents[$path], $commands);
    $shellExamples = str_replace(["\\\r\n", "\\\n"], '', $documents[$path]);
    // Count command examples in Markdown prose and block prefixes as well as raw shell lines.
    $installExamples = preg_match_all($requireCommand, $shellExamples);
    if ($commands[0] !== [$install] || $installExamples !== 1
        || str_contains($documents[$path], $resolutionCondition) === $published) {
        $errors[] = 'RP-INSTALL ' . $path . ': require one exact I18n-only RC install command and matching availability language';
    }
}

if ($errors !== []) {
    fwrite(STDERR, "[i18n-release-docs] Verification failed:\n  " . implode("\n  ", $errors) . "\n");
    exit(1);
}

printf("[i18n-release-docs] %s presentation verified for %s\n", $published ? 'Recorded publication' : 'Qualification', $target);
