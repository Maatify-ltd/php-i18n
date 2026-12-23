#!/usr/bin/env bash
#
# Verify the exact externally distributed RC against its qualified commit.
# See docs/guides/PUBLISHED_ARTIFACT_VERIFICATION.md. The semantic review belongs to
# Release Artifact Verification; this script consumes its accepted evidence.
set -euo pipefail
export GIT_NO_REPLACE_OBJECTS=1

package=maatify/php-i18n
tag="${1:-}"
reference="${2:-}"
evidence="${3:-}"
evidence_sha256="${4:-}"
# RC.1 and RC.2 were qualified before evidence files existed.
historical=false
if [[ "$tag" == 'v1.0.0-rc.1' || "$tag" == 'v1.0.0-rc.2' ]]; then
    historical=true
fi
if [[ $# -lt 2 || $# -gt 4 || ! "$tag" =~ ^v1\.0\.0-rc\.[1-9][0-9]*$ || ! "$reference" =~ ^[0-9a-f]{40}$ ]]; then
    echo 'Usage: bash scripts/ci/verify-published-artifact.sh <published-tag> <qualified-sha> <accepted-evidence-file> <accepted-evidence-sha256>' >&2
    exit 2
fi
root="$(git -C "$(dirname "${BASH_SOURCE[0]}")" rev-parse --show-toplevel)"
[[ -z "$evidence" || "$evidence" == /* ]] || evidence="$PWD/$evidence"

# Record why publication integrity is not proven:
#   evidence      the qualification input is missing or inconsistent
#   channel       the qualified content is intact, but Packagist or its dist serves something else
#   content       the qualified content itself is defective, so a new exact release is needed
#   undetermined  the cause needs investigation
cause=undetermined
fail() {
    cause="$1"
    printf '[published-artifact] %s\n' "$2" >&2
    exit 1
}
# Use a cause only for the exit statuses that prove it. Any other status is a failure of the
# check itself, for example a read error or a missing tool.
judge() {
    local status="$1" proven="$2"
    if [[ " $proven " == *" $status "* ]]; then
        fail "$3" "$4"
    fi
    fail undetermined "A check could not run (status $status): $4"
}

work="$(mktemp -d)"
finish() {
    local status=$?
    if [[ "$status" -ne 0 ]]; then
        printf '[published-artifact] publication-integrity=NOT-PASS cause=%s\n' "$cause" >&2
    fi
    if rm -rf "$work" && [[ ! -e "$work" ]]; then
        [[ "$status" -ne 0 ]] || printf '[published-artifact] publication-integrity=PASS\n'
        printf '[published-artifact] target=%s sha=%s cleanup=pass exit=%s\n' "$tag" "$reference" "$status"
    else
        printf '[published-artifact] target=%s sha=%s cleanup=fail exit=1\n' "$tag" "$reference" >&2
        exit 1
    fi
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if ! tagged="$(git -C "$root" rev-parse --verify "refs/tags/$tag^{commit}" 2>/dev/null)" || [[ "$tagged" != "$reference" ]]; then
    fail evidence 'The local tag does not identify the recorded qualified SHA'
fi

mkdir "$work/expected" "$work/consumer" "$work/home" "$work/composer-home" "$work/cache"
git -C "$root" archive --format=tar "$reference" > "$work/expected.tar"
tar -xf "$work/expected.tar" -C "$work/expected"
# Packagist serves the GitHub archive of the tag, so the Git archive is the qualified
# representation. It is fixed here, before anything is installed.
if [[ "$historical" == false ]]; then
    php "$work/expected/scripts/ci/release-evidence.php" verify "$evidence" "$evidence_sha256" "${tag#v}" "$reference" "$work/expected" \
        || judge "$?" 1 evidence 'The retained Release Artifact Verification evidence is missing or inconsistent'
fi
curl -qfsS "https://repo.packagist.org/p2/$package.json" > "$work/registry.json"
normalized_version="1.0.0.0-RC${tag##*.}"
# jq exits with 1 or 4 when it evaluates the metadata and finds no matching record.
jq -es --arg package "$package" --arg tag "$tag" --arg normalized "$normalized_version" --arg ref "$reference" '
  select(length == 1)
  | .[0] as $response
  | $response.packages[$package]
  | select(type == "array")
  | select(all(.[]; type == "object"))
  | if $response.minified == "composer/2.0" then
      # Composer p2 records inherit unchanged top-level fields from the preceding version.
      [foreach .[] as $record ({}; . + $record | with_entries(select(.value != "__unset")))]
    elif $response.minified == null then .
    else empty end
  | map(select(.version_normalized == $normalized or .version == $tag or .version == ($tag | ltrimstr("v"))))
  | select(length == 1)
  | .[0] | select(.name == $package and .version == $tag and .version_normalized == $normalized)
  | select(.source.reference == $ref and .dist.reference == $ref)
  | select((.dist.type | type == "string" and length > 0) and (.dist.url | type == "string" and length > 0))
  | {name, version, source, dist}
' "$work/registry.json" > "$work/resolved-release.json" \
    || judge "$?" '1 4' channel 'Expected one exact Packagist release record with the qualified source and dist references'

isolated_composer() {
    env -i "PATH=$PATH" "HOME=$work/home" "COMPOSER_HOME=$work/composer-home" \
        "COMPOSER_CACHE_DIR=$work/cache" composer --no-plugins --no-scripts "$@"
}

cd "$work/consumer"
printf '%s\n' '{"minimum-stability":"stable","prefer-stable":true}' > composer.json
isolated_composer --version
# Retain only release-relevant settings with values from the isolated root.
if ! isolated_composer config --list --source | awk '
  /^\[preferred-install\] (auto|source|dist) \(default\)$/ { preference = $0; preferences++ }
  /^\[repositories\.packagist\.org\.type\] composer \(default\)$/ { repo_type = $0; types++ }
  /^\[repositories\.packagist\.org\.url\] https:\/\/repo\.packagist\.org \(default\)$/ { repo_url = $0; urls++ }
  END {
    if (preferences != 1 || types != 1 || urls != 1) exit 1
    print preference
    print repo_type
    print repo_url
  }
'; then
    printf '[published-artifact] Unable to record isolated Composer configuration\n' >&2
    exit 1
fi
printf '[published-artifact] Composer root settings: '
jq -c '{ "minimum-stability": ."minimum-stability", "prefer-stable": ."prefer-stable" }' composer.json
install_preference='--prefer-install=dist'
printf '[published-artifact] Effective install override: %s\n' "$install_preference"

requirements=("$package:${tag#v}@RC")
constraint="$(jq -er '.require["maatify/php-persistence"] // ""' "$work/expected/composer.json")"
persistence_version=""
case "$constraint" in
    '^1.1'|'')
        ;;
    *)
        persistence_version="${constraint#>=}"
        persistence_version="${persistence_version%% *}"
        if [[ "$tag" != 'v1.0.0-rc.2' || ! "$persistence_version" =~ ^1\.0\.0-rc\.[1-9][0-9]*$ ]] ||
            [[ "$constraint" != ">=$persistence_version <=$persistence_version" ]]; then
            fail content "Unexpected Persistence constraint: $constraint"
        fi
        requirements+=("maatify/php-persistence:$persistence_version@RC")
        ;;
esac

printf '[published-artifact] exact requirements: %s\n' "${requirements[*]}"
isolated_composer require "${requirements[@]}" "$install_preference" --no-interaction \
    > "$work/composer-install.log" 2>&1 || { cat "$work/composer-install.log" >&2; exit 1; }

jq -es --arg package "$package" --arg tag "$tag" --arg normalized "$normalized_version" \
    --slurpfile registry "$work/resolved-release.json" '
  select(length == 1)
  | .[0].packages
  | select(type == "array")
  | map(select(.name == $package))
  | select(length == 1)
  | .[0] | select(.version == $tag and .version_normalized == $normalized)
  | select(."installation-source" == "dist" and ."install-path" == "../maatify/php-i18n")
  | select(.source == $registry[0].source and .dist == $registry[0].dist)
  | {name, version, "installation-source", "install-path", source, dist}
' vendor/composer/installed.json \
    || judge "$?" '1 4' channel 'Installed I18n does not match the exact Packagist dist and reference'

if [[ -n "$constraint" ]]; then
    if ! jq -e --arg expected "$persistence_version" '
      .packages | map(select(.name == "maatify/php-persistence"))
      | select(length == 1) | .[0]
      | select(
          if $expected == "" then .version | test("^v?1\\.[1-9][0-9]*\\.[0-9]+$")
          else (.version | ltrimstr("v")) == $expected end
        )
      | {name, version, "installation-source", source, dist}
    ' vendor/composer/installed.json; then
        fail undetermined 'Expected one installed eligible Persistence record'
    fi
fi

installed="$work/consumer/vendor/maatify/php-i18n"
regular='Expected regular files and directories in the'
special_path="$(find "$work/expected" ! -type d ! -type f -print -quit)" || judge "$?" '' content "$regular qualified artifact"
[[ -z "$special_path" ]] || fail content "$regular qualified artifact"
special_path="$(find "$installed" ! -type d ! -type f -print -quit)" || judge "$?" '' channel "$regular installed artifact"
[[ -z "$special_path" ]] || fail channel "$regular installed artifact"
diff -qr "$work/expected" "$installed" || judge "$?" 1 channel 'The installed dist differs from the qualified archive'
for file in composer.json README.md LICENSE CHANGELOG.md SECURITY.md \
    I18N_PACKAGE_REFERENCE.md docs/guides/USAGE_GUIDE.md llms.txt \
    schema/schema.i18n.sql examples/01-core-wiring-and-first-translation.php; do
    if [[ ! -f "$installed/$file" ]]; then
        fail content "Missing required file: $file"
    fi
done
if [[ -e "$installed/composer.lock" || -e "$installed/vendor" ]]; then
    fail content 'The published content includes composer.lock or vendor'
fi
php -r 'require "vendor/autoload.php"; exit(class_exists(Maatify\I18n\Consumer\Service\TranslationReadService::class) ? 0 : 1);'
# RC.1 and RC.2 predate this boundary, and their published files cannot change.
if [[ "$historical" == false ]]; then
    # The full tree shows files that the archive itself should have contained.
    mkdir "$work/source"
    GIT_INDEX_FILE="$work/index" git -C "$root" read-tree "$reference"
    GIT_INDEX_FILE="$work/index" git -C "$root" checkout-index --all --prefix="$work/source/"
    bash "$work/expected/scripts/ci/check-release-archive.sh" installed-dist "$installed" "$work/source" \
        || judge "$?" 1 content 'The published content breaks the distribution boundary'
fi
printf '[published-artifact] Verified package metadata, required files, complete content and production autoload at %s\n' "$reference"
