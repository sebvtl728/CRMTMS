#!/bin/bash
# usage: release-after.sh <pr> <version> — merge the PR if green, then tag and publish <version> once main carries it.
PR=$1; VERSION=$2
bash "$(dirname "$0")/merge-if-green.sh" "$PR" || exit 1
git fetch -q origin
V=$(git show origin/main:tms/VERSION)
echo "main=$V"
[ "$V" = "$VERSION" ] || { echo "VERSION mismatch"; exit 1; }
git tag "v$VERSION" origin/main && git push -q origin "v$VERSION" || exit 1
sleep 30
RUN=$(gh run list --workflow=release.yml --branch "v$VERSION" --limit 1 --json databaseId -q '.[0].databaseId')
gh run watch "$RUN" --interval 30 >/dev/null 2>&1
echo "release $VERSION: $(gh run view "$RUN" --json conclusion -q .conclusion)"
gh release list --limit 2
