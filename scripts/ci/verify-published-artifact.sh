#!/usr/bin/env bash
#
# Verify the exact externally distributed RC against its qualified commit.
# See docs/guides/PUBLISHED_ARTIFACT_VERIFICATION.md for the semantic review.
set -euo pipefail
export GIT_NO_REPLACE_OBJECTS=1

package=maatify/php-i18n
tag="${1:-}"
reference="${2:-}"
if [[ $# -ne 2 || ! "$tag" =~ ^v1\.0\.0-rc\.[1-9][0-9]*$ || ! "$reference" =~ ^[0-9a-f]{40}$ ]]; then
    echo 'Usage: bash scripts/ci/verify-published-artifact.sh <published-tag> <qualified-sha>' >&2
    exit 2
fi
root="$(git -C "$(dirname "${BASH_SOURCE[0]}")" rev-parse --show-toplevel)"
if ! tagged="$(git -C "$root" rev-parse --verify "refs/tags/$tag^{commit}" 2>/dev/null)" || [[ "$tagged" != "$reference" ]]; then
    echo '[published-artifact] The local tag does not identify the recorded qualified SHA' >&2
    exit 1
fi

work="$(mktemp -d)"
finish() {
    local status=$?
    if rm -rf "$work" && [[ ! -e "$work" ]]; then
        printf '[published-artifact] target=%s sha=%s cleanup=pass exit=%s\n' "$tag" "$reference" "$status"
    else
        printf '[published-artifact] target=%s sha=%s cleanup=fail exit=1\n' "$tag" "$reference" >&2
        exit 1
    fi
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir "$work/expected" "$work/consumer" "$work/home" "$work/composer-home" "$work/cache"
git -C "$root" archive --format=tar "$reference" > "$work/expected.tar"
tar -xf "$work/expected.tar" -C "$work/expected"
curl -qfsS "https://repo.packagist.org/p2/$package.json" > "$work/registry.json"
jq -e --arg package "$package" --arg tag "$tag" --arg ref "$reference" '
  .packages[$package][] | select(.name == $package and .version == $tag)
  | select(.source.reference == $ref and .dist.reference == $ref)
  | select((.dist.type | type == "string" and length > 0) and (.dist.url | type == "string" and length > 0))
  | {name, version, source, dist}
' "$work/registry.json" > "$work/resolved-release.json"

isolated_composer() {
    env -i "PATH=$PATH" "HOME=$work/home" "COMPOSER_HOME=$work/composer-home" \
        "COMPOSER_CACHE_DIR=$work/cache" composer --no-plugins --no-scripts "$@"
}

cd "$work/consumer"
printf '%s\n' '{"minimum-stability":"stable","prefer-stable":true}' > composer.json
isolated_composer --version
requirements=("$package:${tag#v}@RC")
constraint="$(jq -er '.require["maatify/php-persistence"] // ""' "$work/expected/composer.json")"
persistence_version=""
case "$constraint" in
    '^1.0'|'')
        ;;
    *)
        persistence_version="${constraint#>=}"
        persistence_version="${persistence_version%% *}"
        if [[ "$tag" != 'v1.0.0-rc.2' || ! "$persistence_version" =~ ^1\.0\.0-rc\.[1-9][0-9]*$ ]] ||
            [[ "$constraint" != ">=$persistence_version <=$persistence_version" ]]; then
            printf '[published-artifact] Unexpected Persistence constraint: %s\n' "$constraint" >&2
            exit 1
        fi
        requirements+=("maatify/php-persistence:$persistence_version@RC")
        ;;
esac

printf '[published-artifact] exact requirements: %s\n' "${requirements[*]}"
isolated_composer require "${requirements[@]}" --prefer-install=dist --no-interaction \
    > "$work/composer-install.log" 2>&1 || { cat "$work/composer-install.log" >&2; exit 1; }

if ! jq -e --arg package "$package" --arg tag "$tag" --slurpfile registry "$work/resolved-release.json" '
  .packages[] | select(.name == $package and .version == $tag)
  | select(."installation-source" == "dist" and ."install-path" == "../maatify/php-i18n")
  | select(.source == $registry[0].source and .dist == $registry[0].dist)
  | {name, version, "installation-source", "install-path", source, dist}
' vendor/composer/installed.json; then
    printf '[published-artifact] Installed I18n does not match the exact Packagist dist and reference\n' >&2
    exit 1
fi

if [[ -n "$constraint" ]]; then
    jq -e --arg expected "$persistence_version" '
      .packages[] | select(.name == "maatify/php-persistence")
      | select(
          if $expected == "" then .version | test("^v?1\\.[0-9]+\\.[0-9]+$")
          else (.version | ltrimstr("v")) == $expected end
        )
      | {name, version, "installation-source", source, dist}
    ' vendor/composer/installed.json
fi

installed="$work/consumer/vendor/maatify/php-i18n"
diff -qr "$work/expected" "$installed"
for file in composer.json README.md LICENSE CHANGELOG.md SECURITY.md \
    I18N_PACKAGE_REFERENCE.md docs/guides/USAGE_GUIDE.md llms.txt \
    schema/schema.i18n.sql examples/01-core-wiring-and-first-translation.php; do
    if [[ ! -f "$installed/$file" ]]; then
        printf '[published-artifact] Missing required file: %s\n' "$file" >&2
        exit 1
    fi
done
test ! -e "$installed/composer.lock"
test ! -e "$installed/vendor"
php -r 'require "vendor/autoload.php"; exit(class_exists(Maatify\I18n\Consumer\Service\TranslationReadService::class) ? 0 : 1);'
if [[ "$tag" == 'v1.0.0-rc.3' ]]; then
    php "$work/expected/scripts/ci/check-release-presentation.php" "$installed" qualified
fi
printf '[published-artifact] Verified package metadata, required files, complete content and production autoload at %s\n' "$reference"
