#!/usr/bin/env bash
# Builds the installable plugin zip from a commit (HEAD unless another is
# given). The zip holds one folder, circleone-datahub/, and leaves out the
# files marked export-ignore in .gitattributes.
set -euo pipefail
cd "$(dirname "$0")/.."

slug="circleone-datahub"

git archive --format=zip --prefix="$slug/" --output="$slug.zip" "${1:-HEAD}"
unzip -l "$slug.zip"
