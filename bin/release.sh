#!/usr/bin/env bash
# Publishes one folder of the current commit as the root of its own release branch.
# Usage: bin/release.sh <folder> <branch>
# InstaWP can only place a whole branch in one folder, so the theme and plugin each need one.
set -euo pipefail

folder=$1
branch=$2

source_tree=$(git rev-parse "HEAD:$folder")

# BUILD holds the id of the released folder. The site prints it, which shows what is live.
index_dir=$(mktemp -d)
trap 'rm -rf "$index_dir"' EXIT
export GIT_INDEX_FILE="$index_dir/index"
git read-tree "$source_tree"
build=$(printf '%s\n' "$source_tree" | git hash-object -w --stdin)
git update-index --add --cacheinfo "100644,$build,BUILD"
tree=$(git write-tree)

parent=()
if [ -n "$(git ls-remote --heads origin "$branch")" ]; then
	git fetch -q --no-tags origin "$branch"
	if [ "$(git rev-parse 'FETCH_HEAD^{tree}')" = "$tree" ]; then
		echo "$branch is already up to date."
		exit 0
	fi
	parent=(-p "$(git rev-parse FETCH_HEAD)")
fi

commit=$(git commit-tree "$tree" "${parent[@]}" -m "Release $(git rev-parse --short HEAD): $(git log -1 --format=%s)")
git push -q origin "$commit:refs/heads/$branch"
echo "$branch now holds $source_tree."
