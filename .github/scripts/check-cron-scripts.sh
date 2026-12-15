#!/usr/bin/env bash
# Checks for the cron scripts in scripts/, run by .github/workflows/shellcheck.yml.
# Needs shellcheck, gcc, and shlib checked out beside this repository.

set -eu

cd "$(dirname "$0")/../../scripts"

# Run from scripts/ so shellcheck -x finds ../../shlib/deployfns.
shellcheck -x weeklyupdate morningupdate dailyupdate rssgenerate ../.github/scripts/check-cron-scripts.sh

# weeklyupdate finds the Wikipedia dump date with this pattern, with or without
# a trailing slash after the date.
dump_date() {
    printf '%s\n' "$1" | grep -oE 'href="enwiki/[0-9]{8}' | head -n 1 | grep -oE '[0-9]{8}' || true
}
grep -F 'href="enwiki/[0-9]{8}' weeklyupdate >/dev/null
test "$(dump_date '<a href="enwiki/20261201">enwiki</a>')" = 20261201
test "$(dump_date '<a href="enwiki/20260701/">enwiki</a>')" = 20260701

# run-with-lockfile must pass on the command's exit status, not report success.
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
gcc -o "$tmp/run-with-lockfile" run-with-lockfile.c
if "$tmp/run-with-lockfile" "$tmp/lock" "exit 1"; then rc=0; else rc=$?; fi
test "$rc" -eq 1
