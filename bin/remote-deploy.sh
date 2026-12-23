#!/usr/bin/env bash
# Runs on the WordPress server. Usage: remote-deploy.sh <archive> [wordpress path]
# Replaces only the Aniphelia theme and plugin folders.
set -euo pipefail

archive=$1
root=${2:-}

if [ -z "$root" ]; then
	mapfile -t found < <(find -L "$HOME" -maxdepth 5 -name wp-config.php -not -path '*/wp-content/*' 2>/dev/null)
	if [ "${#found[@]}" -ne 1 ]; then
		echo "Found ${#found[@]} WordPress installs. Set the INSTAWP_PATH repository variable." >&2
		printf '  %s\n' "${found[@]}" >&2
		exit 1
	fi
	root=$(dirname "${found[0]}")
fi

if [ ! -d "$root/wp-content/themes" ] || [ ! -d "$root/wp-content/plugins" ]; then
	echo "$root is not a WordPress folder." >&2
	exit 1
fi

stage=$(mktemp -d "$root/wp-content/.aniphelia-deploy.XXXXXX")
trap 'rm -rf "$stage"' EXIT
tar -xzf "$archive" -C "$stage"

for item in themes/aniphelia plugins/aniphelia-hub; do
	test -d "$stage/wp-content/$item"
done
for item in themes/aniphelia plugins/aniphelia-hub; do
	target="$root/wp-content/$item"
	if [ -e "$target" ]; then
		mv "$target" "$stage/old-$(basename "$item")"
	fi
	mv "$stage/wp-content/$item" "$target"
done

cd "$root"
wp theme activate aniphelia
wp plugin activate aniphelia-hub
wp cache flush
echo "Deployed. WordPress $(wp core version), PHP $(wp eval 'echo PHP_VERSION;')"
