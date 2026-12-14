# Email domain checks

When someone joins, signs up for an alert or asks to change their email address, the site asks
[UserCheck](https://www.usercheck.com/) about the domain of the address and keeps what it says. Admins can then
filter the users and alerts pages by disposable, relay, no mailbox, flagged as spam and unchecked domains. A check
never stops anyone signing up: it only records. The terms are in [`GLOSSARY.md`](../GLOSSARY.md).

This is the OpenAustralia.org.au part of openaustralia/openaustralia#1100, following Right to Know's version
(openaustralia/righttoknow#1201). There is no spam score here to add to, so a check is a record for admins to filter by.

## What is sent

Only the domain, the text after the last `@`, goes to UserCheck, for example `GET /domain/example.org`. The part before
the `@` is never sent, and nothing logs the domain or the address. A domain can still identify someone, such as a
personal domain, so the privacy policy needs to say a third party sees the domain.

## Settings

All in `conf/general`, and all optional. Nothing is sent while `USERCHECK_API_KEY` is empty or missing.

| Constant | Default | Meaning |
| --- | --- | --- |
| `USERCHECK_API_KEY` | empty | The key for this site. Empty turns checks off. |
| `USERCHECK_API_URL` | `https://api.usercheck.com` | Where the API is. |
| `USERCHECK_MONTHLY_LIMIT` | 10000 | The most attempts in any 31 days. |
| `USERCHECK_LIVE_RESERVE` | 3000 | How many of those the on-demand script leaves for sign-ups. |

The limit and reserve are placeholders, not measured figures. Set them from the dry run below. UserCheck's credits
are shared by every site on the account, so this site's limit is its share of them.

Production's `conf/general` is templated by Ansible in the infrastructure repository, which needs the same constants.

## How it behaves

- A reply that is slow (over 2 seconds), throttled, malformed or an error is recorded as a failed attempt, and the
  sign-up carries on. Any exception in a check is swallowed, so a check can't break a sign-up.
- A result stands for 28 days. After that the domain is asked about again the next time someone signs up with it.
  The admin filters use the newest result however old, so a flagged domain stays in its filter.
- The budget counts every attempt in the last 31 days, failed ones included, as UserCheck may charge for them.
- One lookup a second is held across web processes with a one second lock in the database cache. A lookup that loses
  the race is skipped and recorded as nothing.
- Everything is in the `email_domain_checks` table: one row for each attempt, with the domain and the verdicts.

## Checking the addresses we already hold

`scripts/check-email-domains.php`, run from the `scripts` directory:

```sh
php check-email-domains.php --dry-run    # counts only, sends nothing, needs no key
php check-email-domains.php --limit=50   # a small real run first
php check-email-domains.php              # everything left, within the budget
```

It checks each domain of a user or alert that has never had a successful check, one a second, and stops at `--limit` or
when only the live reserve is left. It prints counts only. It exits 1 if any lookup failed or was left for next time, so
run it again to carry on.

## Rolling it out

Nothing changes until a key is set, so merging is safe. Before turning it on in production:

1. The privacy policy covers sending the domain, and only the domain, to UserCheck. The wording is a public position,
   so the CEO signs it off.
2. This site has its own UserCheck key and a limit that fits the shared credits, set from the dry run's count.
3. Run `php check-email-domains.php --dry-run` in production, and set `USERCHECK_MONTHLY_LIMIT` and
   `USERCHECK_LIVE_RESERVE` so the first run fits well inside them.

Then:

1. Set `USERCHECK_API_KEY` and the limits in `conf/general`.
2. Run `php check-email-domains.php --limit=50`, then look at the Email domain filters on the admin Users and Alerts pages.
3. Run `php check-email-domains.php` for the rest, again if it exits 1.
4. From then on sign-ups are checked as they happen.

Unlike Right to Know there is nothing to set to `0` first, as no check blocks anyone.

To turn it off, empty `USERCHECK_API_KEY`. Results already recorded stay and still filter.

## Not verified

The credits and per-second limit of OAF's UserCheck plan are not checked against the plan page. The CEO says the
plan has 200,000 credits across all OAF sites, and UserCheck's public API docs give 1 request a second only for the
free plan. Check the plan page before setting the limits above.
