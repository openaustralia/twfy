#!/usr/bin/env bash
# Saves the alert emails for the sample data as pages in www/docs/percy, for Percy to screenshot. Sends nothing.
# Needs the sample data loaded and indexed for search.

set -euo pipefail

cd "$(dirname "$0")/../../scripts"

pages=../www/docs/percy
emails=$(mktemp -d)
trap 'rm -rf "$emails"' EXIT

# Search every batch in the index, whenever it was added
[ -e alerts-lastsent ] || printf '1\n0\n' > alerts-lastsent

# The day after the first sample day with speeches in both chambers. The mailer skips anything over 8 weeks older
php alertmailer.php --save-to="$emails" --today=2020-02-05

rm -rf "$pages"
mkdir -p "$pages"
for email in "$emails"/*.txt; do
    {
        echo '<!doctype html><html lang="en-AU"><meta charset="utf-8"><title>Alert email</title>'
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">'
        echo '<pre style="white-space: pre-wrap; overflow-wrap: anywhere">'
        # Read as the character set that send_email() declares, so it looks as it would in an inbox
        iconv -f iso-8859-1 -t utf-8 "$email" | sed -e 's/&/\&amp;/g' -e 's/</\&lt;/g'
        echo '</pre></html>'
    } > "$pages/$(basename "$email" .txt).html"
done
