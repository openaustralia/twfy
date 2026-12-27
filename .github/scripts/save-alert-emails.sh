#!/usr/bin/env bash
# Saves the alert emails for the sample data as pages in www/docs/percy, for Percy to screenshot. Sends nothing.
# Needs the sample data loaded and indexed for search.

set -euo pipefail

cd "$(dirname "$0")/../../scripts"

pages=../www/docs/percy
emails=$(mktemp -d)
new_emails=$(mktemp -d)
trap 'rm -rf "$emails" "$new_emails"' EXIT

# Search every batch in the index, whenever it was added
[ -e alerts-lastsent ] || printf '1\n0\n' > alerts-lastsent

# The day after the first sample day with speeches in both chambers. The mailer skips anything over 8 weeks older
php alertmailer.php --save-to="$emails" --today=2020-02-05
php alertmailer.php --save-to="$new_emails" --today=2020-02-05 --new-design

rm -rf "$pages"
mkdir -p "$pages"

# Shows plain text from stdin as a page
text_page() {
    echo '<!doctype html><html lang="en-AU"><meta charset="utf-8"><title>Alert email</title>'
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">'
    echo '<pre style="white-space: pre-wrap; overflow-wrap: anywhere">'
    sed -e 's/&/\&amp;/g' -e 's/</\&lt;/g'
    echo '</pre></html>'
}

for email in "$emails"/*.txt; do
    # Read as the character set that send_email() declares, so it looks as it would in an inbox
    iconv -f iso-8859-1 -t utf-8 "$email" | text_page > "$pages/$(basename "$email" .txt).html"
done

for email in "$new_emails"/*.html; do
    name=$(basename "$email" .html)
    # Load the logo and photos from the server Percy is looking at
    sed -E 's#src="https://[^/"]+/#src="/#g' "$email" > "$pages/new-$name.html"
    text_page < "$new_emails/$name.txt" > "$pages/new-text-$name.html"
done
