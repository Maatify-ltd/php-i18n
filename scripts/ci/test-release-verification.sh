#!/usr/bin/env bash
# Deterministic qualification inputs and offline PAV regression checks.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
php_bin="${I18N_PHP_BIN:-php}"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
qualified="$work/qualified"
target=1.0.0-rc.3
prior=1.0.0-rc.2
packagist=https://packagist.org/packages/maatify/php-i18n#v
github=https://github.com/Maatify-ltd/php-i18n/releases/tag/v
prior_state="At preparation, Release Candidate [\`$prior\`]($packagist$prior) was available on Packagist."
artifact_state="Release Candidate artifact \`$target\` was unpublished at preparation."
support_state='No Published Stable release or Stable support line existed at preparation.'
install="composer require maatify/php-i18n:$target@RC"
install_condition="The command resolves once \`$target\` is published on Packagist."

# All regression variants start with the same test-owned qualification state.
mkdir -p "$qualified/docs/guides" "$qualified/scripts/ci" "$qualified/schema" "$qualified/examples"
printf '%s\n' '{"name":"maatify/php-i18n","require":{"maatify/php-persistence":"^1.0"}}' > "$qualified/composer.json"
for document in README.md llms.txt I18N_PACKAGE_REFERENCE.md docs/guides/USAGE_GUIDE.md; do
    printf '%s\n' "$artifact_state $prior_state $support_state" > "$qualified/$document"
done
printf '%s\n' "$artifact_state $support_state" > "$qualified/SECURITY.md"
for document in README.md docs/guides/USAGE_GUIDE.md; do
    printf '\n%s\n\n```bash\n%s\n```\n' "$install_condition" "$install" >> "$qualified/$document"
done
cat > "$qualified/CHANGELOG.md" <<EOF
## [Unreleased]

## [$target]

- Use \`maatify/php-persistence:^1.0\`.

## [$prior] - 2026-11-14

- Previously available at $packagist$prior.

[$prior]: $github$prior
EOF
for required in LICENSE schema/schema.i18n.sql examples/01-core-wiring-and-first-translation.php; do
    printf 'Qualified test bytes for %s\n' "$required" > "$qualified/$required"
done

candidate="$work/specimen"
check() {
    "$php_bin" "$root/scripts/ci/check-release-presentation.php" "$candidate" "$1"
}
expect_failure() {
    local message="$1"
    shift
    if "$@" > "$work/failure.log" 2>&1 || ! grep -Fq "$message" "$work/failure.log"; then
        cat "$work/failure.log" >&2
        printf '[release-regression] Expected rejection containing %s\n' "$message" >&2
        exit 1
    fi
}

cp -R "$qualified" "$candidate"
check qualified
printf '%s\n' 'composer require maatify/php-i18n:1.0.0-rc.2@RC' >> "$candidate/README.md"
expect_failure 'one exact I18n-only RC install command' check qualified
cp "$qualified/README.md" "$candidate/README.md"
printf '\n## [%s] - 2026-01-01\n' "$target" >> "$candidate/CHANGELOG.md"
expect_failure 'require one exact RC.3 entry' check qualified
cp "$qualified/CHANGELOG.md" "$candidate/CHANGELOG.md"
printf '\nRelease Candidate [`%s`](%s%s) is available on Packagist.\n' "$target" "$packagist" "$target" >> "$candidate/SECURITY.md"
expect_failure 'SECURITY.md: keep exact artifact identity' check qualified
cp "$qualified/SECURITY.md" "$candidate/SECURITY.md"
printf '\nI18n 1.0.0 is a supported Stable release.\n' >> "$candidate/SECURITY.md"
expect_failure 'SECURITY.md: keep exact artifact identity' check qualified

live_state="Release Candidate [\`$target\`]($packagist$target) is available on Packagist. I18n has no Published Stable release or Stable support line."
for document in README.md SECURITY.md llms.txt I18N_PACKAGE_REFERENCE.md docs/guides/USAGE_GUIDE.md; do
    printf '%s\n' "$live_state" > "$candidate/$document"
done
for document in README.md docs/guides/USAGE_GUIDE.md; do
    printf '\n```bash\n%s\n```\n' "$install" >> "$candidate/$document"
done
sed "s/^## \[1\.0\.0-rc\.3\]$/## [$target] - 2026-01-01/" "$qualified/CHANGELOG.md" > "$candidate/CHANGELOG.md"
printf '[%s]: %s%s\n' "$target" "$github" "$target" >> "$candidate/CHANGELOG.md"
check checkout
expect_failure 'require one exact RC.3 entry' check qualified

# Exercise PAV's real orchestration against a test-owned release, using network
# and Composer stand-ins only. The case does not need any repository release tag.
cp "$root/scripts/ci/"{verify-published-artifact.sh,check-release-presentation.php} "$qualified/scripts/ci/"
git init --quiet --template='' "$qualified"
git -C "$qualified" add --all
GIT_AUTHOR_DATE=2026-01-01T00:00:00+00:00 GIT_COMMITTER_DATE=2026-01-01T00:00:00+00:00 \
    git -C "$qualified" -c user.name=Fixture -c user.email=fixture@example.invalid -c commit.gpgsign=false \
    -c core.hooksPath=/dev/null commit --quiet -m 'Qualified test archive'
reference="$(git -C "$qualified" rev-parse HEAD)"
git -C "$qualified" -c tag.gpgsign=false tag "v$target" "$reference"
mkdir "$work/bin" "$work/install-tmp"
jq -n --arg ref "$reference" --arg tag "v$target" '
  {packages:{"maatify/php-i18n":[{
    name:"maatify/php-i18n", version:$tag,
    source:{type:"git",url:"https://example.invalid/test.git",reference:$ref},
    dist:{type:"zip",url:"https://example.invalid/test.zip",reference:$ref,shasum:""}
  }]}}
' > "$work/registry.json"
cat > "$work/bin/curl" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
[[ $# -eq 2 && "$1" == '-qfsS' && "$2" == 'https://repo.packagist.org/p2/maatify/php-i18n.json' ]]
cat "$(dirname "$0")/../registry.json"
SH
cat > "$work/bin/composer" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
shim="$(cd "$(dirname "$0")/.." && pwd)"
[[ "$1" == '--no-plugins' && "$2" == '--no-scripts' ]]
shift 2
if [[ "$1" == '--version' ]]; then
    echo 'Fixture Composer'
    exit 0
fi
[[ $# -eq 4 && "$1" == require && "$2" == 'maatify/php-i18n:1.0.0-rc.3@RC' ]]
[[ "$3" == '--prefer-install=dist' && "$4" == '--no-interaction' ]]
jq -e '."minimum-stability" == "stable" and ."prefer-stable" == true' composer.json >/dev/null
mkdir -p vendor/maatify/php-i18n vendor/composer
git -C "$shim/qualified" archive HEAD | tar -xf - -C vendor/maatify/php-i18n

mode=dist
if [[ -f "$shim/source-mode" ]]; then
    mode=source
fi
jq --arg mode "$mode" '
  {packages:[
    (.packages["maatify/php-i18n"][0] + {"installation-source":$mode,"install-path":"../maatify/php-i18n"}),
    {name:"maatify/php-persistence",version:"v1.0.0","installation-source":"dist"}
  ]}
' "$shim/registry.json" > vendor/composer/installed.json
printf '%s\n' '<?php namespace Maatify\I18n\Consumer\Service; final class TranslationReadService {}' > vendor/autoload.php
if [[ -f "$shim/changed-content" ]]; then
    printf '\nchanged\n' >> vendor/maatify/php-i18n/README.md
fi
SH
chmod +x "$work/bin/curl" "$work/bin/composer"

pav() {
    TMPDIR="$work/install-tmp" PATH="$work/bin:$PATH" \
        bash "$qualified/scripts/ci/verify-published-artifact.sh" "v$target" "$1"
}
pav "$reference" > "$work/verified.log"
grep -Fq 'cleanup=pass exit=0' "$work/verified.log"
expect_failure 'tag does not identify the recorded qualified SHA' pav 0123456789012345678901234567890123456789
touch "$work/source-mode"
expect_failure 'Installed I18n does not match the exact Packagist dist and reference' pav "$reference"
rm "$work/source-mode"
touch "$work/changed-content"
expect_failure 'README.md' pav "$reference"
test -z "$(ls -A "$work/install-tmp")"
printf '[release-regression] Qualification, publication transition, Stable dist, byte mismatch and cleanup verified\n'
