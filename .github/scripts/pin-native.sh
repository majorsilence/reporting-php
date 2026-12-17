#!/usr/bin/env bash
# Pin native.sha256 to a majorsilence/Reporting release: the assets this package downloads the rdlnative library
# from, and their checksums. Run it as part of matching the package to a new release.
#
#   usage: pin-native.sh <tag>      e.g. pin-native.sh v27.0.0-alpha.17
#
# Requires: gh.
set -euo pipefail

tag="${1:?usage: pin-native.sh <tag>}"
cd "$(dirname "$0")/../.."
gh api "repos/majorsilence/Reporting/releases/tags/$tag" \
  --jq '.assets[] | select(.name | test("-majorsilence-reporting-rdlnative-[a-z0-9-]+\\.zip$")) | "\(.digest | ltrimstr("sha256:"))  \(.name)"' \
  | sort -k2 > native.sha256.new
[ "$(wc -l < native.sha256.new)" -eq 5 ] || { echo "expected 5 rdlnative assets in $tag" >&2; cat native.sha256.new >&2; exit 1; }
grep -Evq '^[0-9a-f]{64}  ' native.sha256.new && { echo "an asset has no sha256 digest" >&2; exit 1; }
mv native.sha256.new native.sha256
cat native.sha256
