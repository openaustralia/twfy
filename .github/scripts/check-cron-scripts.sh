#!/usr/bin/env bash
# Checks for the cron scripts in scripts/, run by .github/workflows/shellcheck.yml.
# Needs shellcheck, gcc, php, and shlib checked out beside this repository.

set -eu

cd "$(dirname "$0")/../../scripts"

# Run from scripts/ so shellcheck -x finds ../../shlib/deployfns.
shellcheck -x weeklyupdate morningupdate stateupdate dailyupdate rssgenerate ../.github/scripts/check-cron-scripts.sh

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

# A failure must not prevent the other states from running. Never send a
# members-only state to the Hansard parser, or import members during a dry run.
stub="$tmp/stub"
mkdir -p "$stub/twfy/scripts" "$stub/twfy/conf" "$stub/shlib" "$stub/openaustralia-parser/bin"
cp stateupdate consts "$stub/twfy/scripts/"
cp ../../shlib/deployfns "$stub/shlib/"
cat > "$stub/twfy/conf/general" <<CONF
<?php
define ("RAWDATA", "$stub/pwdata/");
define ("STATE_HANSARD_UPDATE", "nsw vic sa wa nt act tas qld");
CONF
touch "$stub/openaustralia-parser/check-tas-results.rb"
cat > "$stub/openaustralia-parser/bin/run" <<'RUN'
#!/usr/bin/env bash
echo "$1 ${2:-}" >> "$STUB_LOG"
[[ ${2:-} != nsw && $1 != check-tas-results.rb ]]
RUN
chmod +x "$stub/openaustralia-parser/bin/run"
cat > "$stub/twfy/artisan" <<'ARTISAN'
<?php
file_put_contents(getenv('STUB_LOG'), "members " . $argv[3] . "\n", FILE_APPEND);
ARTISAN
export STUB_LOG="$tmp/calls"
job="$stub/twfy/scripts/stateupdate"
if "$job" >/dev/null 2>&1; then rc=0; else rc=$?; fi
test "$rc" -eq 1
test "$(grep -c '^members' "$STUB_LOG")" = 8
test "$(grep '^sync-state' "$STUB_LOG" | cut -d' ' -f2 | tr '\n' ' ')" = "nsw vic sa wa nt act "
grep -q '^check-tas-results' "$STUB_LOG"
: > "$STUB_LOG"
"$job" --daily act
test ! -s "$STUB_LOG"
DRY_RUN=1 "$job" act
test "$(cat "$STUB_LOG")" = "sync-state.rb act"
if "$job" tas >/dev/null 2>&1; then exit 1; fi
grep -q '^members tas' "$STUB_LOG"
