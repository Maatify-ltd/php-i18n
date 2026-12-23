#!/usr/bin/env bash
#
# Mechanical part of Release Artifact Verification for the exact target and commit.
# See docs/guides/RELEASE_ARTIFACT_VERIFICATION.md for the Lead's semantic review.
#
# Usage: verify-release-artifact.sh [<candidate-sha>] [<new-evidence-file>]
set -euo pipefail

root="$(git -C "$(dirname "${BASH_SOURCE[0]}")" rev-parse --show-toplevel)"
target=1.0.0-rc.3
sha="$(git -C "${root}" rev-parse --verify "${1:-HEAD}^{commit}")"
output="${2:-}"
if [[ -n "${output}" && -e "${output}" ]]; then
    echo "[release-artifact] Evidence file already exists: ${output}" >&2
    exit 2
fi
work="$(mktemp -d)"
finish() {
    local status=$?
    rm -rf "${work}"
    printf '[release-artifact] target=%s sha=%s exit=%s\n' "${target}" "${sha}" "${status}"
}
trap finish EXIT

git init --quiet "${work}/source"
git -C "${work}/source" fetch --quiet --no-tags "${root}" "${sha}"
git -C "${work}/source" checkout --quiet --detach "${sha}"
git -C "${work}/source" archive --format=tar "${sha}" > "${work}/git.tar"
composer --no-plugins --no-scripts --working-dir="${work}/source" archive --format=tar --dir="${work}" --file=composer

for format in git composer; do
    artifact="${work}/${format}"
    mkdir "${artifact}"
    tar -xf "${work}/${format}.tar" -C "${artifact}"

    bash "${work}/source/scripts/ci/check-release-archive.sh" "${format}" "${artifact}" "${work}/source"
    php "${work}/source/scripts/ci/check-release-presentation.php" "${artifact}" qualified
    printf '[release-artifact] %s archive structure and tracked content passed\n' "${format}"
done

bash "${work}/source/scripts/ci/check-docs.sh" qualified

# Confirm that Composer also discards files created during local development.
for fixture in .env consumer-verification/.env.local auth.json consumer-verification/auth.json \
    fixture.pem consumer-verification/fixture.key .idea/workspace.xml .vscode/settings.json \
    .claude/settings.local.json .DS_Store Thumbs.db .phpunit.cache/results .phpunit.result.cache .phpstan.cache .php-cs-fixer.cache \
    local.tmp local.patch vendor/fixture composer.lock consumer-verification/vendor/fixture consumer-verification/composer.lock; do
    path="${work}/source/${fixture}"
    mkdir -p "$(dirname "${path}")"
    (set -o noclobber; printf '{}\n' > "${path}")
done
composer --no-plugins --no-scripts --working-dir="${work}/source" archive --format=tar --dir="${work}" --file=composer-local
mkdir "${work}/composer-local"
tar -xf "${work}/composer-local.tar" -C "${work}/composer-local"
diff -qr "${work}/composer" "${work}/composer-local"
printf '[release-artifact] Composer archive excludes local development files\n'

php "${work}/source/scripts/ci/release-evidence.php" create "${target}" "${sha}" "${work}/git" "${work}/composer" \
    > "${work}/evidence.json"
cat "${work}/evidence.json"
if [[ -n "${output}" ]]; then
    cp "${work}/evidence.json" "${output}"
fi
printf '[release-artifact] Mechanical checks passed. Qualification still needs the recorded Lead acceptance\n'
