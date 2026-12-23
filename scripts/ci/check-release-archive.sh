#!/usr/bin/env bash
#
# Check one extracted distribution against the qualified source tree: every required file
# with its exact bytes, no prohibited file, and working relative links.
#
# Release Artifact Verification runs it on both archives, and Published Artifact
# Verification runs it on the installed dist.
#
# Usage: check-release-archive.sh <label> <extracted-artifact> <qualified-source>
#
# The qualified source is a full tree of the commit, without archive exclusions.
# Exit 1 is a proven defect in the artifact. Exit 2 means that the check could not run.
set -euo pipefail

if [[ $# -ne 3 || ! -d "$2" || ! -d "$3" ]]; then
    echo 'Usage: bash scripts/ci/check-release-archive.sh <label> <extracted-artifact> <qualified-source>' >&2
    exit 2
fi
label="$1"
artifact="$2"
source="$3"

defect() {
    printf '%s: %s\n' "${label}" "$1" >&2
    exit 1
}
unable() {
    printf '%s: the check could not run: %s\n' "${label}" "$1" >&2
    exit 2
}

# The first five govern only the development of this repository (Composer Package Standard section 26).
excluded=(.agents .claude AGENTS.md CLAUDE.md docs/php-engineering-standards
    .git vendor composer.lock consumer-verification/vendor consumer-verification/composer.lock
    dcos docs/decisions schema/migrations/2026-10-02-translation-type.sql
    tests/Fixtures/Schema/schema.pre-s1.i18n.sql tests/Fixtures/Schema/schema.rc2.i18n.sql
    tests/Integration/TranslationTypeMigrationTest.php
    tests/Integration/ExactLanguageWritesMigrationTest.php
    tests/Unit/PhpRuntimeSecurityGateTest.php)

# These must exist even if the source itself lost them.
required=(composer.json README.md CHANGELOG.md SECURITY.md LICENSE llms.txt
    I18N_PACKAGE_REFERENCE.md docs/guides/USAGE_GUIDE.md examples/07-translation-key-preview.php
    schema/schema.i18n.sql schema/translation-key-preview.sql schema/migrations/2026-11-18-exact-language-writes.sql
    src/Management/Service/TranslationKeyPreviewService.php)
# The source decides the rest: all runtime files, examples, schema files and documents.
# errexit does not apply inside this substitution, so every step stops it explicitly.
# Otherwise a partial listing would drop requirements and pass.
listing="$(
    cd "${source}" || exit 1
    find . -maxdepth 1 -type f -name '*.md' || exit 1
    for directory in src examples schema docs BOOK; do
        [[ ! -d "${directory}" ]] || find "${directory}" -type f || exit 1
    done
)" || unable 'cannot list the qualified source'
known="$(printf '\n%s' "${required[@]}")"$'\n'
while IFS= read -r file; do
    file="${file#./}"
    [[ "${known}" != *$'\n'"${file}"$'\n'* ]] || continue
    for path in "${excluded[@]}"; do
        [[ "${file}" != "${path}" && "${file}" != "${path}/"* ]] || continue 2
    done
    required+=("${file}")
done <<< "${listing}"

for file in "${required[@]}"; do
    [[ -f "${artifact}/${file}" ]] || defect "missing ${file} (RP-FILES)"
    status=0
    cmp -s "${source}/${file}" "${artifact}/${file}" || status=$?
    case "${status}" in
        0) ;;
        1) defect "${file} differs from the qualified source (RP-DIST)" ;;
        *) unable "cannot compare ${file}" ;;
    esac
done

for path in "${excluded[@]}"; do
    # -e follows links, so -L is needed to see a dangling one.
    if [[ -e "${artifact}/${path}" || -L "${artifact}/${path}" ]]; then
        defect "unexpected ${path} (RP-DIST)"
    fi
done
unexpected="$(find "${artifact}" \
    -name '.env' -o -name '.env.*' -o -name auth.json -o -name '*.pem' -o -name '*.key' \
    -o -name .idea -o -name .vscode -o -name .DS_Store -o -name Thumbs.db \
    -o -name .phpunit.cache -o -name .phpunit.result.cache -o -name .phpstan.cache -o -name .php-cs-fixer.cache \
    -o -name '*.tmp' -o -name '*.patch')" || unable 'cannot list the artifact'
[[ -z "${unexpected}" ]] || defect "unexpected files (RP-DIST)"$'\n'"${unexpected}"

# An exclusion must not break a link in a document that is still shipped.
for file in "${required[@]}"; do
    [[ "${file}" == *.md || "${file}" == llms.txt ]] || continue
    links="$(awk '/^```/ { fenced = !fenced; next } !fenced' "${artifact}/${file}" \
        | { grep -oE '\]\([^)#[:space:]]+' || [[ $? -eq 1 ]]; })" || unable "cannot read the links of ${file}"
    while IFS= read -r link; do
        link="${link#](}"
        [[ -n "${link}" && ! "${link}" =~ ^(https?|mailto): ]] || continue
        [[ -e "${artifact}/$(dirname "${file}")/${link}" ]] || defect "${file} links to ${link}, which is not shipped (RP-FILES)"
    done <<< "${links}"
done
printf '[release-archive] %s: %s required files with exact bytes, prohibited files and relative links passed\n' \
    "${label}" "${#required[@]}"
