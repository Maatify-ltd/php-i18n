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
printf '%s\n' '{"name":"maatify/php-i18n","require":{"maatify/php-persistence":"^1.1"}}' > "$qualified/composer.json"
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

- Use \`maatify/php-persistence:^1.1\`.

## [$prior] - 2026-11-14

- Previously available at $packagist$prior.

[$prior]: $github$prior
EOF
for required in LICENSE schema/schema.i18n.sql schema/translation-key-preview.sql \
    schema/migrations/2026-11-18-exact-language-writes.sql \
    examples/01-core-wiring-and-first-translation.php examples/07-translation-key-preview.php \
    src/Management/Service/TranslationKeyPreviewService.php src/ValueObject/LanguageCode.php; do
    mkdir -p "$(dirname "$qualified/$required")"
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
for document in README.md docs/guides/USAGE_GUIDE.md; do
    for competing_install in \
        "composer require maatify/php-i18n:$prior@RC" \
        "Alternatively, run \`composer require maatify/php-i18n:$prior@RC\`." \
        "> composer require maatify/php-i18n:$prior@RC" \
        "composer --no-plugins require maatify/php-i18n:$prior@RC maatify/php-persistence:1.0.0-rc.1@RC" \
        "Alternatively, run \`composer -d '/tmp/example app' --no-plugins require maatify/php-i18n:$prior@RC\`."; do
        printf '\n%s\n' "$competing_install" >> "$candidate/$document"
        expect_failure "$document: require one exact I18n-only RC install command" check qualified
        cp "$qualified/$document" "$candidate/$document"
    done
    printf '\n```bash\ncomposer require %s\n    maatify/php-i18n:%s@RC\n```\n' '\' "$prior" >> "$candidate/$document"
    expect_failure "$document: require one exact I18n-only RC install command" check qualified
    cp "$qualified/$document" "$candidate/$document"
done
printf '\n## [%s] - 2026-01-01\n' "$target" >> "$candidate/CHANGELOG.md"
expect_failure 'require one exact RC.3 entry' check qualified
cp "$qualified/CHANGELOG.md" "$candidate/CHANGELOG.md"
printf '\nRelease Candidate [`%s`](%s%s) is available on Packagist.\n' "$target" "$packagist" "$target" >> "$candidate/SECURITY.md"
expect_failure 'SECURITY.md: keep exact artifact identity' check qualified
cp "$qualified/SECURITY.md" "$candidate/SECURITY.md"
printf '\nI18n 1.0.0 is a supported Stable release.\n' >> "$candidate/SECURITY.md"
expect_failure 'SECURITY.md: keep exact artifact identity' check qualified
cp "$qualified/SECURITY.md" "$candidate/SECURITY.md"
stable_claims=('Stable support is now available.' $'Stable support is\nnow available.' 'I18n now offers Stable support.')
for stable_claim in "${stable_claims[@]}"; do
    printf '\n%s\n' "$stable_claim" >> "$candidate/SECURITY.md"
    expect_failure 'SECURITY.md: keep exact artifact identity' check qualified
    cp "$qualified/SECURITY.md" "$candidate/SECURITY.md"
done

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
for stable_claim in "${stable_claims[@]}"; do
    printf '\n%s\n' "$stable_claim" >> "$candidate/SECURITY.md"
    expect_failure 'SECURITY.md: show current availability' check checkout
    printf '%s\n' "$live_state" > "$candidate/SECURITY.md"
done

# Exercise the archive check that RAV and PAV share.
archive="$work/archive"
archive_check() {
    bash "$root/scripts/ci/check-release-archive.sh" fixture "$archive" "$qualified"
}
cp -R "$qualified" "$archive"
cp "$qualified/llms.txt" "$candidate/llms.txt.qualified"
archive_check
# The last two are required only because the qualified source contains them.
for required in LICENSE docs/guides/USAGE_GUIDE.md \
    src/ValueObject/LanguageCode.php examples/01-core-wiring-and-first-translation.php; do
    rm "$archive/$required"
    expect_failure "fixture: missing $required" archive_check
    cp "$qualified/$required" "$archive/$required"
done
for prohibited in .agents .claude AGENTS.md CLAUDE.md docs/php-engineering-standards docs/decisions vendor composer.lock; do
    printf 'prohibited\n' > "$archive/$prohibited"
    expect_failure "fixture: unexpected $prohibited" archive_check
    rm "$archive/$prohibited"
done
# A dangling link is still a shipped path, although its target does not exist.
for prohibited in AGENTS.md docs/php-engineering-standards; do
    ln -s missing-target "$archive/$prohibited"
    expect_failure "fixture: unexpected $prohibited" archive_check
    rm "$archive/$prohibited"
done
for prohibited in .env auth.json src/private.key; do
    printf 'prohibited\n' > "$archive/$prohibited"
    expect_failure 'fixture: unexpected files' archive_check
    rm "$archive/$prohibited"
done
for changed in composer.json CHANGELOG.md schema/schema.i18n.sql; do
    printf '\nchanged\n' >> "$archive/$changed"
    expect_failure "fixture: $changed differs from the qualified source" archive_check
    cp "$qualified/$changed" "$archive/$changed"
done
# A link to a file that is not shipped, in a document that is otherwise identical.
for tree in "$archive" "$qualified"; do
    printf '\n[Decisions](docs/decisions/INDEX.md)\n' >> "$tree/llms.txt"
done
expect_failure 'llms.txt links to docs/decisions/INDEX.md, which is not shipped' archive_check
for tree in "$archive" "$qualified"; do
    cp "$candidate/llms.txt.qualified" "$tree/llms.txt"
done
archive_check

# Exercise PAV's real orchestration against a test-owned release, using network
# and Composer stand-ins only. The case does not need any repository release tag.
cp "$root/scripts/ci/"{verify-published-artifact.sh,verify-release-artifact.sh,check-release-archive.sh,check-release-presentation.php,release-evidence.php} "$qualified/scripts/ci/"
# RAV runs the documentation gate of its candidate. The fixture has none, and calling the
# real one would start this script again.
printf 'exit 0\n' > "$qualified/scripts/ci/check-docs.sh"
git init --quiet --template='' "$qualified"
git -C "$qualified" add --all
GIT_AUTHOR_DATE=2026-01-01T00:00:00+00:00 GIT_COMMITTER_DATE=2026-01-01T00:00:00+00:00 \
    git -C "$qualified" -c user.name=Fixture -c user.email=fixture@example.invalid -c commit.gpgsign=false \
    -c core.hooksPath=/dev/null commit --quiet -m 'Qualified test archive'
reference="$(git -C "$qualified" rev-parse HEAD)"
git -C "$qualified" -c tag.gpgsign=false tag "v$target" "$reference"
mkdir "$work/bin" "$work/install-tmp"
jq -n --arg ref "$reference" --arg tag "v$target" --arg normalized "1.0.0.0-RC${target##*.}" '
  {packages:{"maatify/php-i18n":[{
    name:"maatify/php-i18n", version:$tag, version_normalized:$normalized,
    source:{type:"git",url:"https://example.invalid/test.git",reference:$ref},
    dist:{type:"zip",url:"https://example.invalid/test.zip",reference:$ref,shasum:""}
  }]}}
' > "$work/registry.json"
jq '
  {packages:[
    (.packages["maatify/php-i18n"][0] + {"installation-source":"dist","install-path":"../maatify/php-i18n"}),
    {name:"maatify/php-persistence",version:"v1.1.0","installation-source":"dist"}
  ]}
' "$work/registry.json" > "$work/installed.json"
cat > "$work/bin/curl" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
[[ $# -eq 2 && "$1" == '-qfsS' && "$2" == 'https://repo.packagist.org/p2/maatify/php-i18n.json' ]]
shim="$(cd "$(dirname "$0")/.." && pwd)"
if [[ -f "$shim/registry-response.json" ]]; then
    cat "$shim/registry-response.json"
else
    cat "$shim/registry.json"
fi
SH
cat > "$work/bin/composer" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
shim="$(cd "$(dirname "$0")/.." && pwd)"
[[ "$1" == '--no-plugins' && "$2" == '--no-scripts' ]]
shift 2
if [[ "$1" == --working-dir=* ]]; then
    [[ $# -eq 5 && "$2" == archive && "$3" == '--format=tar' && "$4" == --dir=* && "$5" == --file=composer* ]]
    # composer-loses-license stands in for a wrong exclusion of a required file.
    [[ ! -f "$shim/composer-loses-license" ]] || set -- "$@" ':(exclude)LICENSE'
    git -C "${1#*=}" archive --format=tar HEAD -- . "${@:6}" > "${4#*=}/${5#*=}.tar"
    exit 0
fi
if [[ "$1" == '--version' ]]; then
    echo 'Fixture Composer'
    exit 0
fi
if [[ "$1" == config ]]; then
    [[ $# -eq 3 && "$2" == '--list' && "$3" == '--source' && -z "${COMPOSER_AUTH:-}" ]]
    printf '%s\n' \
        '[preferred-install] dist (default)' \
        '[repositories.packagist.org.type] composer (default)' \
        '[repositories.packagist.org.url] https://repo.packagist.org (default)' \
        '[github-oauth.example.invalid] test-only-credential (fixture)'
    exit 0
fi
[[ $# -eq 4 && "$1" == require && "$2" == 'maatify/php-i18n:1.0.0-rc.3@RC' ]]
[[ "$3" == '--prefer-install=dist' && "$4" == '--no-interaction' ]]
jq -e '."minimum-stability" == "stable" and ."prefer-stable" == true' composer.json >/dev/null
if [[ -f "$shim/failed-download" ]]; then
    echo 'Fixture download failure' >&2
    exit 1
fi
mkdir -p vendor/maatify/php-i18n vendor/composer
git -C "$shim/qualified" archive HEAD | tar -xf - -C vendor/maatify/php-i18n

if [[ -f "$shim/installed-response.json" ]]; then
    cp "$shim/installed-response.json" vendor/composer/installed.json
else
    cp "$shim/installed.json" vendor/composer/installed.json
fi
printf '%s\n' '<?php namespace Maatify\I18n\Consumer\Service; final class TranslationReadService {}' > vendor/autoload.php
if [[ -f "$shim/changed-content" ]]; then
    printf '\nchanged\n' >> vendor/maatify/php-i18n/README.md
fi
if [[ -f "$shim/linked-content" ]]; then
    mv vendor/maatify/php-i18n/README.md "$shim/matching-readme.md"
    ln -s "$shim/matching-readme.md" vendor/maatify/php-i18n/README.md
fi
SH
# Stand in for a comparison tool that fails instead of finding a difference.
for tool in diff find; do
    printf '#!/usr/bin/env bash\nif [[ -f "%s/broken-%s" || "$1" == "${BROKEN_SUBTREE:-none}" ]]; then exit 2; fi\nexec "%s" "$@"\n' \
        "$work" "$tool" "$(command -v "$tool")" > "$work/bin/$tool"
done
chmod +x "$work/bin/"*

pav() {
    TMPDIR="$work/install-tmp" PATH="$work/bin:$PATH" COMPOSER_AUTH='test-only-environment' \
        bash "$qualified/scripts/ci/verify-published-artifact.sh" "v$target" "$1" "${2-$accepted}" "${3-$(sha256 "${2-$accepted}")}"
}
sha256() {
    "$php_bin" -r 'echo is_file($argv[1]) ? hash_file("sha256", $argv[1]) : "";' "$1"
}

# RAV's real entry point must reject a defective archive in either format.
rav() {
    TMPDIR="$work/install-tmp" PATH="$work/bin:$PATH" \
        bash "$qualified/scripts/ci/verify-release-artifact.sh" "$@"
}
touch "$work/composer-loses-license"
expect_failure 'composer: missing LICENSE' rav "$reference" "$work/rejected.json"
rm "$work/composer-loses-license"
if [[ -e "$work/rejected.json" ]]; then
    printf '[release-regression] A rejected candidate produced evidence\n' >&2
    exit 1
fi
grep -Fq '[release-artifact] git archive structure and tracked content passed' "$work/failure.log"
grep -Fq "sha=$reference exit=1" "$work/failure.log"

# A clean candidate gives reproducible evidence, which is not usable before acceptance.
evidence() {
    "$php_bin" "$root/scripts/ci/release-evidence.php" "$@"
}
acceptance_record=https://example.invalid/acceptance
verdicts=(RP-ID-TARGET=pass RP-INSTALL=pass RP-SEC-LIFECYCLE=pass RP-NO-FALSE-PUB=pass RP-TIME-SCOPE=pass RP-CL-SEMANTIC=pass)
accepted="$work/accepted.json"
rav "$reference" "$work/evidence.json" > "$work/rav.log"
rav "$reference" "$work/evidence-again.json" > /dev/null
cmp "$work/evidence.json" "$work/evidence-again.json"
expect_failure 'Evidence file already exists' rav "$reference" "$work/evidence.json"
evidence accept "$work/evidence.json" "$acceptance_record" "${verdicts[@]}" > "$accepted"
expect_failure 'Missing semantic verdicts: RP-CL-SEMANTIC' evidence accept "$work/evidence.json" "$acceptance_record" "${verdicts[@]:0:5}"
expect_failure 'The acceptance record must be an https URL' evidence accept "$work/evidence.json" '' "${verdicts[@]}"

# PAV rejects incomplete, failing or mismatched evidence before it contacts the channel.
expect_evidence_failure() {
    expect_failure "$1" pav "$reference" "$2" "${3-$(sha256 "$2")}"
    grep -Fq 'publication-integrity=NOT-PASS cause=evidence' "$work/failure.log"
    if grep -Fq 'Fixture Composer' "$work/failure.log"; then
        printf '[release-regression] Invalid evidence reached the distribution channel\n' >&2
        exit 1
    fi
}
changed_evidence() {
    jq "$1" "$accepted" > "$work/changed-evidence.json"
    expect_evidence_failure "$2" "$work/changed-evidence.json"
}
expect_evidence_failure 'Evidence file is missing' ''
expect_evidence_failure 'Evidence has no Lead acceptance' "$work/evidence.json"
evidence accept "$work/evidence.json" "$acceptance_record" "${verdicts[@]:0:5}" RP-CL-SEMANTIC=fail > "$work/changed-evidence.json"
expect_evidence_failure 'no passing Lead verdict for RP-CL-SEMANTIC' "$work/changed-evidence.json"
changed_evidence '.package = "example/other"' 'Evidence package does not match'
changed_evidence '.target = "1.0.0-rc.4"' 'Evidence target does not match'
changed_evidence '.sha = "0123456789012345678901234567890123456789"' 'Evidence sha does not match'
changed_evidence 'del(.mechanical["RP-DIST"])' 'no passing mechanical result for RP-DIST'
changed_evidence 'del(.archives.composer)' 'Evidence for the composer archive is incomplete'

# An edit after acceptance fails against the SHA-256 in the work record.
recorded_failure="$work/recorded-failure.json"
evidence accept "$work/evidence.json" "$acceptance_record" "${verdicts[@]:0:5}" RP-CL-SEMANTIC=fail > "$recorded_failure"
jq --indent 4 '.acceptance.semantic["RP-CL-SEMANTIC"] = "pass"' "$recorded_failure" > "$work/changed-evidence.json"
expect_evidence_failure 'does not match the SHA-256 in the work record' "$work/changed-evidence.json" "$(sha256 "$recorded_failure")"
jq --indent 4 '.acceptance.record = "https://example.invalid/other"' "$accepted" > "$work/changed-evidence.json"
expect_evidence_failure 'does not match the SHA-256 in the work record' "$work/changed-evidence.json" "$(sha256 "$accepted")"
expect_failure 'without a recorded acceptance' evidence accept "$recorded_failure" "$acceptance_record" "${verdicts[@]}"

# Incomplete or contradictory archive evidence fails both before acceptance and in PAV.
unacceptable_evidence() {
    jq "$1" "$work/evidence.json" > "$work/changed-evidence.json"
    expect_failure "$2" evidence accept "$work/changed-evidence.json" "$acceptance_record" "${verdicts[@]}"
    changed_evidence "$1" "$2"
}
unacceptable_evidence 'del(.archives.composer.files)' 'Evidence for the composer archive is incomplete'
unacceptable_evidence '.archives.composer.release_files["README.md"] = "0"' 'Evidence for the composer archive is incomplete'
unacceptable_evidence '.archives.composer.release_files["README.md"] = ("a" * 64)' \
    'different hashes for README.md in the two archives'
# Accepting altered hashes does not help, because PAV recomputes them from the qualified SHA.
jq '.archives[].release_files["README.md"] = ("a" * 64)' "$work/evidence.json" > "$work/altered.json"
evidence accept "$work/altered.json" "$acceptance_record" "${verdicts[@]}" > "$work/changed-evidence.json"
expect_evidence_failure 'differs from the qualified Git archive' "$work/changed-evidence.json"

expect_registry_failure() {
    jq "$1" "$work/registry.json" > "$work/registry-response.json"
    expect_failure 'Expected one exact Packagist release record' pav "$reference"
    grep -Fq 'cause=channel' "$work/failure.log"
    if grep -Fq 'exact requirements:' "$work/failure.log"; then
        printf '[release-regression] Invalid registry metadata reached installation\n' >&2
        exit 1
    fi
    rm "$work/registry-response.json"
}

expect_installed_failure() {
    jq "$1" "$work/installed.json" > "$work/installed-response.json"
    expect_failure "$2" pav "$reference"
    grep -Fq "cause=$3" "$work/failure.log"
    rm "$work/installed-response.json"
}
pav "$reference" > "$work/verified.log"
grep -Fq 'cleanup=pass exit=0' "$work/verified.log"
grep -Fq 'publication-integrity=PASS' "$work/verified.log"
grep -Fq "[release-evidence] Accepted evidence matches $target at $reference: $acceptance_record" "$work/verified.log"
grep -Fq 'Fixture Composer' "$work/verified.log"
grep -Fxq '[preferred-install] dist (default)' "$work/verified.log"
grep -Fxq '[repositories.packagist.org.url] https://repo.packagist.org (default)' "$work/verified.log"
grep -Fxq '[published-artifact] Composer root settings: {"minimum-stability":"stable","prefer-stable":true}' "$work/verified.log"
grep -Fxq '[published-artifact] Effective install override: --prefer-install=dist' "$work/verified.log"
if grep -Eq 'test-only-(credential|environment)' "$work/verified.log"; then
    printf '[release-regression] Unexpected credential in Composer evidence\n' >&2
    exit 1
fi

expect_failure 'tag does not identify the recorded qualified SHA' pav 0123456789012345678901234567890123456789
grep -Fq 'cause=evidence' "$work/failure.log"
expect_registry_failure '.packages["maatify/php-i18n"] = []'
expect_registry_failure '.packages["maatify/php-i18n"][0].dist.reference = "wrong-sha"'
expect_registry_failure '.packages["maatify/php-i18n"] += [.packages["maatify/php-i18n"][0] | .dist.url = "https://example.invalid/conflict.zip"]'
expect_registry_failure '.packages["maatify/php-i18n"] += [.packages["maatify/php-i18n"][0] | .dist.reference = "wrong-sha"]'
expect_registry_failure '.packages["maatify/php-i18n"] += [.packages["maatify/php-i18n"][0]
    | .version = "V1.0.0-RC.3" | .dist.url = "https://example.invalid/conflict.zip"]'
expect_registry_failure '.minified = "composer/2.0" | .packages["maatify/php-i18n"] += [
    {version:"V1.0.0-RC.3",dist:(.packages["maatify/php-i18n"][0].dist | .url = "https://example.invalid/conflict.zip")}
]'
expect_registry_failure '.minified = "composer/2.0" | .packages["maatify/php-i18n"] |=
    [(.[0] | .version = "v1.0.0-rc.4" | .version_normalized = "1.0.0.0-RC4"),
     (.[0] | del(.name, .source) | .dist = "__unset")]'
jq '.minified = "composer/2.0" | .packages["maatify/php-i18n"] |=
    [(.[0] | .version = "v1.0.0-rc.4" | .version_normalized = "1.0.0.0-RC4"),
     (.[0] | del(.name, .source, .dist))]' "$work/registry.json" > "$work/registry-response.json"
pav "$reference" > "$work/minified.log"
grep -Fq 'cleanup=pass exit=0' "$work/minified.log"
rm "$work/registry-response.json"

installed_error='Installed I18n does not match the exact Packagist dist and reference'
expect_installed_failure '.packages |= map(select(.name != "maatify/php-i18n"))' "$installed_error" channel
expect_installed_failure '.packages += [.packages[0]]' "$installed_error" channel
expect_installed_failure '.packages += [.packages[0] | .version = "v1.0.0-rc.2"]' "$installed_error" channel
expect_installed_failure '.packages[0]."installation-source" = "source"' "$installed_error" channel
expect_installed_failure '.packages[0].version_normalized = "1.0.0.0-RC2"' "$installed_error" channel
expect_installed_failure '.packages[1].version = "v1.0.0"' 'Expected one installed eligible Persistence record' undetermined
expect_installed_failure '.packages += [.packages[1] | .version = "v1.1.1"]' 'Expected one installed eligible Persistence record' undetermined
touch "$work/linked-content"
expect_failure 'Expected regular files and directories in the installed artifact' pav "$reference"
rm "$work/linked-content"
touch "$work/changed-content"
expect_failure 'The installed dist differs from the qualified archive' pav "$reference"
grep -Fq 'cause=channel' "$work/failure.log"
rm "$work/changed-content"
for tool in diff find; do
    touch "$work/broken-$tool"
    expect_failure 'A check could not run (status 2)' pav "$reference"
    grep -Fq 'cause=undetermined' "$work/failure.log"
    rm "$work/broken-$tool"
done
# Only one part of the source listing fails. The rest must not pass as a complete list.
rm "$archive/src/ValueObject/LanguageCode.php"
expect_failure 'fixture: missing src/ValueObject/LanguageCode.php' archive_check
for subtree in . src schema; do
    BROKEN_SUBTREE="$subtree" PATH="$work/bin:$PATH" \
        expect_failure 'fixture: the check could not run: cannot list the qualified source' archive_check
done
cp "$qualified/src/ValueObject/LanguageCode.php" "$archive/src/ValueObject/LanguageCode.php"
BROKEN_SUBTREE=src expect_failure 'cannot list the qualified source' pav "$reference"
grep -Fq 'cause=undetermined' "$work/failure.log"
touch "$work/failed-download"
expect_failure 'Fixture download failure' pav "$reference"
grep -Fq 'cause=undetermined' "$work/failure.log"
rm "$work/failed-download"
# A dist that matches its tag and evidence is still rejected when the content itself is
# defective. RAV refuses this commit, so the test builds the wrong evidence directly.
printf 'prohibited\n' > "$qualified/AGENTS.md"
git -C "$qualified" add AGENTS.md
git -C "$qualified" -c user.name=Fixture -c user.email=fixture@example.invalid -c commit.gpgsign=false \
    -c core.hooksPath=/dev/null commit --quiet -m 'Qualified test archive with a governance file'
governed="$(git -C "$qualified" rev-parse HEAD)"
git -C "$qualified" -c tag.gpgsign=false tag --force "v$target" "$governed" >/dev/null
for record in registry installed; do
    sed "s/$reference/$governed/g" "$work/$record.json" > "$work/$record-response.json"
done
mkdir "$work/governed"
git -C "$qualified" archive "$governed" | tar -xf - -C "$work/governed"
evidence create "$target" "$governed" "$work/governed" "$work/governed" > "$work/governed.json"
evidence accept "$work/governed.json" "$acceptance_record" "${verdicts[@]}" > "$work/governed-accepted.json"
expect_failure 'installed-dist: unexpected AGENTS.md' pav "$governed" "$work/governed-accepted.json"
grep -Fq 'cause=content' "$work/failure.log"
expect_failure 'git: unexpected AGENTS.md' rav "$governed"
grep -Fq "sha=$governed exit=1" "$work/failure.log"
test -z "$(ls -A "$work/install-tmp")"
printf '[release-regression] Qualification, archive boundary, acceptance evidence, publication transition, unique dist evidence, failure causes, Composer settings, byte mismatch and cleanup verified\n'
