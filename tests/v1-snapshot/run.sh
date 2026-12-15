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

# Renders the fixture with the copy of the plugin in $1, writing the output
# to $work/$2.html. On failure, prints WP-CLI's errors before exiting.
render() {
	if ! wp_run --skip-plugins="$slug" eval-file "$plugin_dir/tests/v1-snapshot/render.php" \
		"$1" "$work/fixtures.json" > "$work/$2.html" 2> "$work/$2.log"; then
		echo "v1 snapshot: rendering with $2 failed:" >&2
		cat "$work/$2.log" >&2
		tail -n 20 "$work/$2.html" >&2
		exit 1
	fi
}

render "$work/baseline" baseline
render "$plugin_dir" current

php "$plugin_dir/tests/v1-snapshot/compare.php" "$work/fixtures.json" "$work/baseline.html" "$work/current.html" "$work" > "$work/skipped.txt"
cases=$(grep -c '^=== ' "$work/current.cmp" || true)
skipped=$(grep -c . "$work/skipped.txt" || true)

if [ "$skipped" -gt 0 ]; then
	echo "v1 snapshot: skipped $skipped cases that error under $baseline:"
	sed 's/^/  /' "$work/skipped.txt"
fi

if diff -u --label "$baseline" --label "working tree" "$work/baseline.cmp" "$work/current.cmp"; then
	echo "v1 snapshot: $cases cases render identically to $baseline."
else
	echo "v1 snapshot: output differs from $baseline (see the diff above)." >&2
	exit 1
fi
