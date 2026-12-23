#!/usr/bin/env bash
#
# Check one extracted distribution against the qualified source tree: required files,
# prohibited files and byte equality of the release-facing files.
#
# Release Artifact Verification runs it on both archives, and Published Artifact
# Verification runs it on the installed dist.
#
# Usage: check-release-archive.sh <label> <extracted-artifact> <qualified-source>
set -euo pipefail

if [[ $# -ne 3 || ! -d "$2" || ! -d "$3" ]]; then
    echo 'Usage: bash scripts/ci/check-release-archive.sh <label> <extracted-artifact> <qualified-source>' >&2
    exit 2
fi
label="$1"
artifact="$2"
source="$3"

for required in composer.json README.md CHANGELOG.md SECURITY.md LICENSE llms.txt \
    I18N_PACKAGE_REFERENCE.md docs/guides/USAGE_GUIDE.md examples/07-translation-key-preview.php \
    schema/schema.i18n.sql schema/translation-key-preview.sql schema/migrations/2026-11-18-exact-language-writes.sql \
    src/Management/Service/TranslationKeyPreviewService.php; do
    test -f "${artifact}/${required}" || { echo "${label}: missing ${required} (RP-FILES)" >&2; exit 1; }
done

# Files that only govern development of this repository (Composer Package Standard section 26).
governance=(.agents .claude AGENTS.md CLAUDE.md docs/php-engineering-standards)
for excluded in "${governance[@]}" \
    .git vendor composer.lock consumer-verification/vendor consumer-verification/composer.lock \
    dcos docs/decisions schema/migrations/2026-10-02-translation-type.sql \
    tests/Fixtures/Schema/schema.pre-s1.i18n.sql tests/Fixtures/Schema/schema.rc2.i18n.sql \
    tests/Integration/TranslationTypeMigrationTest.php \
    tests/Integration/ExactLanguageWritesMigrationTest.php \
    tests/Unit/PhpRuntimeSecurityGateTest.php; do
    # -e follows links, so -L is needed to see a dangling one.
    if [[ -e "${artifact}/${excluded}" || -L "${artifact}/${excluded}" ]]; then
        echo "${label}: unexpected ${excluded} (RP-DIST)" >&2
        exit 1
    fi
done
unexpected="$(find "${artifact}" \
    -name '.env' -o -name '.env.*' -o -name auth.json -o -name '*.pem' -o -name '*.key' \
    -o -name .idea -o -name .vscode -o -name .DS_Store -o -name Thumbs.db \
    -o -name .phpunit.cache -o -name .phpunit.result.cache -o -name .phpstan.cache -o -name .php-cs-fixer.cache \
    -o -name '*.tmp' -o -name '*.patch')"
test -z "${unexpected}" || { printf '%s: unexpected files (RP-DIST)\n%s\n' "${label}" "${unexpected}" >&2; exit 1; }

for file in composer.json LICENSE README.md CHANGELOG.md SECURITY.md llms.txt I18N_PACKAGE_REFERENCE.md \
    docs/guides/USAGE_GUIDE.md schema/schema.i18n.sql schema/translation-key-preview.sql \
    schema/migrations/2026-11-18-exact-language-writes.sql; do
    cmp -s "${source}/${file}" "${artifact}/${file}" \
        || { echo "${label}: ${file} differs from the qualified source (RP-DIST)" >&2; exit 1; }
done
printf '[release-archive] %s: required files, prohibited files and release-facing bytes passed\n' "${label}"
