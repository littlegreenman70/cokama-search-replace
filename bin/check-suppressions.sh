#!/usr/bin/env bash
# Fail if plugin PHP sources contain a forbidden PHPCS suppression.
# Scans plugin code and vendor-prefixed (bundled core). Skips Composer vendor, tests, build.
set -eu

ROOT="${1:-.}"
if [ ! -d "$ROOT" ]; then
	echo "check-suppressions: not a directory: $ROOT" >&2
	exit 2
fi

TMP="$(mktemp)"
trap 'rm -f "$TMP"' EXIT

find "$ROOT" -type f -name '*.php' \
	! -path '*/vendor/*' \
	! -path '*/node_modules/*' \
	! -path '*/tests/*' \
	! -path '*/build/*' \
	! -path '*/.git/*' \
	! -path '*/examples/*' \
	-print0 |
	xargs -0 grep -nE 'phpcs:(ignore|disable)|@codingStandardsIgnore' > "$TMP" 2>/dev/null || true

fail=0
count=0
while IFS= read -r line || [ -n "$line" ]; do
	[ -z "$line" ] && continue
	count=$((count + 1))
	if printf '%s\n' "$line" | grep -qE 'phpcs:(ignore|disable)([[:space:]]*--[[:space:]]*$|[[:space:]]*$)'; then
		echo "FORBIDDEN bare suppression: $line" >&2
		fail=1
		continue
	fi
	if printf '%s\n' "$line" | grep -qE '@codingStandardsIgnore(Start|End|Line)([[:space:]]*$)'; then
		echo "FORBIDDEN bare codingStandardsIgnore: $line" >&2
		fail=1
		continue
	fi
	for pat in \
		'WordPress\.Security\.' \
		'WordPress\.DB\.PreparedSQL' \
		'PluginCheck\.Security\.' \
		'WordPress\.PHP\.DiscouragedPHPFunctions\.serialize_unserialize'
	do
		if printf '%s\n' "$line" | grep -qE "$pat"; then
			echo "FORBIDDEN suppression ($pat): $line" >&2
			fail=1
		fi
	done
done < "$TMP"

if [ "$fail" -ne 0 ]; then
	echo "check-suppressions: failed" >&2
	exit 1
fi
echo "check-suppressions: ok ($count suppression line(s) scanned)"
exit 0
