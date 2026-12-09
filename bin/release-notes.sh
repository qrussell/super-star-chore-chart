#!/usr/bin/env bash
# Print the release notes for one version, e.g. bin/release-notes.sh 2.5.0
#
# Source: that version's "## x.y.z" section of CHANGELOG.md, which ends at
# the next "## x.y.z" or "## Unreleased" heading. Every heading inside it is
# promoted one level ("###" becomes "##", "####" becomes "###", a "##" title
# becomes "#"), so old sections can hold notes copied word for word from
# published releases.
# Falls back to the "= x.y.z =" entry in
# readme.txt. GitLab CI, the GitHub release workflow and the release-notes
# sync workflow all use this, so release pages on both sites match.
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="${1#v}"
VRE="$(printf '%s' "$VERSION" | sed 's/\./\\./g')"
NOTES=""
if [ -f CHANGELOG.md ]; then
    NOTES="$(awk -v v="$VRE" '
        $0 ~ "^## +" v "([^0-9.]|$)" { grab = 1; next }
        grab && /^## +(v?[0-9]|[Uu]nreleased)/ { exit }
        grab { if ($0 ~ /^##+ /) sub(/^#/, ""); print }
    ' CHANGELOG.md | sed '/./,$!d')"
fi
if [ -z "$NOTES" ] && [ -f readme.txt ]; then
    NOTES="$(awk -v v="$VRE" '
        $0 ~ "^= *" v " *=" { grab = 1; next }
        grab && /^= .* =/ { exit }
        grab && /^== / { exit }
        grab { print }
    ' readme.txt | sed '/./,$!d')"
fi
printf '%s\n' "${NOTES:-Release $VERSION}"
