#!/usr/bin/env bash
#
# Resolve one end of the declared dependency ranges in a disposable CI checkout.
#
#   latest   uses the actual interpreter. The technical minimum in config.platform.php is
#            removed first, so it cannot hide a newer compatible dependency.
#   lowest   uses the technical minimum platform with the lowest supported versions.
#
# `latest` changes composer.json, so the script refuses to run in a normal working copy.
# To reproduce a mode locally, run it with CI=true in a throwaway clone.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

if [ "${CI:-}" != true ]; then
    echo '[i18n-deps] ERROR: run this in a disposable checkout with CI=true; it changes composer.json' >&2
    exit 1
fi

case "${1:-}" in
    latest)
        composer config --unset platform.php
        composer update --no-interaction --prefer-dist --no-progress
        ;;
    lowest)
        composer update --prefer-lowest --prefer-stable --no-interaction --prefer-dist --no-progress
        ;;
    *)
        echo 'Usage: CI=true bash scripts/ci/resolve-dependencies.sh <latest|lowest>' >&2
        exit 2
        ;;
esac
