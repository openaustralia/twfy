# Updating state parliaments

Deploy the matching state update code in twfy and openaustralia-parser together. Set
`STATE_HANSARD_UPDATE` in `conf/general` to space-separated codes such as `nsw vic sa` for the weekday
`morningupdate` run before search indexing. The default is empty. A daily job that calls
`scripts/stateupdate --daily CODE` defers to the morning schedule when that code is configured there.
Run from the twfy directory to check a state independently.

```sh
DRY_RUN=1 scripts/stateupdate nsw vic
STATE_BACKFILL_LIMIT=3 scripts/stateupdate nsw
```

Dry runs read the live listings and database and show all pending days without importing members, downloading
debates or writing progress. The Tasmanian results check still reports new links. Ordinary runs load the
reviewed member CSVs first. Keep them up to date by hand. New election results and failed steps produce a
non-zero exit code. Other states still run.

| Code | Source |
| --- | --- |
| nsw | XML from 1991. Days with no table of contents are PDF-only. |
| vic | Online debates from December 2018. The monthly index distinguishes online days from PDF-only days. |
| sa | Hansard API events from 2007. Requires Chrome or Chromium. |
| act | Eleventh Assembly PDFs from 6 November 2024. Earlier formats use separate manual extraction. Requires the ACT branches, Australian network access and pdftohtml. |
| wa | Calendar checks from 2021, preferring XML to full-day PDFs. Earlier scans use separate manual extraction. Requires the WA branches. |
| nt | Territory Stories collection supported by the NT downloader (15th Assembly). Requires the NT branches and pdftohtml. |
| tas | Members and Electoral Commission results check only. Debate pages and member speech feeds are unavailable. Requires the Tasmania branches. |
| qld | Members only, where the Queensland member files and loader are installed. |

WA also runs from `dailyupdate` unless configured above. Live access requires Chromium and a network
that can reach Parliament. Install Poppler for PDFs. Multi-day estimates supplements are excluded from the daily transcript feed. For manual imports, supplement the calendar
with full sitting days in `WA_ARCHIVE_DIR`, named `YYYYMMDD_Assembly.pdf` or `YYYYMMDD_Council.pdf`.
Use `WA_OFFLINE=1` with that directory to skip the network. The Council archive starts in 1870 and
the first Assembly day found in the calendar is 20 January 1891. Chrome fetched daily PDFs and XML
from Australia in December 2026. Plain HTTP clients received a JavaScript challenge. Test the actual
scheduled host before enabling updates. Check scanned pages and speaker attribution before publishing.
See [WA republication permissions](https://github.com/openaustralia/openaustralia/issues/218).

The parser compares the listing with `php artisan hansard:state-days CODE`. Each chamber has its own
dates. Missing days, proofs, unknown status and changed listings are candidates. A final with no prior
import fingerprint is verified once. The job records the listing fingerprint and imported row count in
`RAWDATA/state-imports` only after the loader succeeds. A changed count triggers a fresh load, including
when only part of a final day remains. This cannot detect edits that preserve the number of rows.
Deploy both repositories together. Old receipts without counts will cause one recheck per day. Deleting these files causes a recheck. A database gap always overrides a
fingerprint. A revised final that does not change any listing metadata needs a manual refresh.

The ACT loader skips staging and backup folders ending in `.tmp` or `.old` when scanning a directory.
It checks that `event.json` and `day.xml` agree on the date and proof status. A proof cannot replace
a published day, including when you run `hansard:load-act` manually.

Each run attempts up to 20 chamber-days **per state**, newest untried days first, reserving a quarter of
the slots for the oldest retries and proof updates. Subsequent runs continue automatically. Use
`STATE_BACKFILL_LIMIT=0` for an unlimited initial import on a host with enough time and disk space.
`STATE_FIRST_YEAR` overrides the first year for NSW, SA and WA when testing a smaller range. For Chrome
sources, set `BROWSER_PATH` if Ferrum cannot locate the executable.
