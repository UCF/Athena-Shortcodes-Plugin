#!/usr/bin/env bash
#
# Renders every shortcode with this copy of the plugin and with a baseline
# release (0.7.12 by default), with the framework option on v1, and fails
# if the output differs at all.
#
# Usage:
#   tests/v1-snapshot/run.sh [--baseline=<git ref>] [--keep] [<wp-cli global args>...]
#
# Examples:
#   tests/v1-snapshot/run.sh --url=http://localhost/wordpress/
#   tests/v1-snapshot/run.sh --path=/srv/wordpress --baseline=v0.7.12
#
# Run it against a site where this plugin is active. Any other WP-CLI global
# arguments (--url, --path, --allow-root) are passed through.

set -euo pipefail

plugin_dir=$(cd "$(dirname "$0")/../.." && pwd)
slug=$(basename "$plugin_dir")
baseline=v0.7.12
keep=false
wp_args=()

for arg in "$@"; do
	case $arg in
		--baseline=*) baseline=${arg#*=} ;;
		--keep) keep=true ;;
		*) wp_args+=("$arg") ;;
	esac
done

work=$(mktemp -d "${TMPDIR:-/tmp}/athena-sc-v1-snapshot.XXXXXX")
cleanup() {
	git -C "$plugin_dir" worktree remove --force "$work/baseline" >/dev/null 2>&1 || true
	if [ "$keep" = true ]; then
		echo "Kept output in $work"
	else
		rm -rf "$work"
	fi
}
trap cleanup EXIT

wp_run() {
	# ${arr[@]+...} keeps an empty array safe under `set -u` on bash 3.2.
	wp ${wp_args[@]+"${wp_args[@]}"} "$@"
}

git -C "$plugin_dir" worktree add --detach --quiet "$work/baseline" "$baseline"

wp_run eval-file "$plugin_dir/tests/v1-snapshot/fixtures.php" "$work/fixtures.json"

wp_run --skip-plugins="$slug" eval-file "$plugin_dir/tests/v1-snapshot/render.php" \
	"$work/baseline" "$work/fixtures.json" > "$work/baseline.html" 2> "$work/baseline.log"
wp_run --skip-plugins="$slug" eval-file "$plugin_dir/tests/v1-snapshot/render.php" \
	"$plugin_dir" "$work/fixtures.json" > "$work/current.html" 2> "$work/current.log"

cases=$(grep -c '^=== ' "$work/current.html" || true)

if diff -u --label "$baseline" --label "working tree" "$work/baseline.html" "$work/current.html"; then
	echo "v1 snapshot: $cases cases render identically to $baseline."
else
	echo "v1 snapshot: output differs from $baseline (see the diff above)." >&2
	exit 1
fi
