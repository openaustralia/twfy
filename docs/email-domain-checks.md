# Email domain checks

When someone joins, signs up for an alert or asks to change their email address, the site asks
[UserCheck](https://www.usercheck.com/) about the domain of the address and keeps what it says. Admins can then
filter the users and alerts pages by disposable, relay, no mailbox, flagged as spam and unchecked domains. A sign-up
on a disposable domain, or one with no mailbox, is refused. Relay and spam flags only record. The terms are in
[`GLOSSARY.md`](../GLOSSARY.md).

This is the OpenAustralia.org.au part of openaustralia/openaustralia#1100, following Right to Know's version
(openaustralia/righttoknow#1201). There is no spam score here to add to, so the verdicts are a gate and a record for admins to filter by.

## What is sent

Only the domain, the text after the last `@`, goes to UserCheck, for example `GET /domain/example.org`. The part before
the `@` is never sent, and nothing logs the domain or the address. A domain can still identify someone, such as a
personal domain, so the privacy policy needs to say a third party sees the domain.

## Settings

All in `conf/general`, and all optional. Nothing is sent while `USERCHECK_API_KEY` is empty or missing.

Sign-ups, alert sign-ups and email changes are also behind the Email domain checks feature flag
(`UserFeatures::EMAIL_DOMAIN_CHECKS`), off until a Superuser switches it on at `/admin/features.php`. A Superuser can
switch it on for one person by email first, which covers their own `/account` email change but not joining or alert
sign-up, as those people aren't signed in. The flag doesn't touch `check-email-domains.php`, which needs only the key.

| Constant | Default | Meaning |
| --- | --- | --- |
| `USERCHECK_API_KEY` | empty | The key for this site. Empty turns checks off. |
| `USERCHECK_API_URL` | `https://api.usercheck.com` | Where the API is. |
| `USERCHECK_MONTHLY_LIMIT` | 10000 | The most attempts in any 31 days. |
| `USERCHECK_LIVE_RESERVE` | 3000 | How many of those the on-demand script leaves for sign-ups. |
| `USERCHECK_BLOCK` | true | False goes back to recording only, with the key still set. |

The limit and reserve are placeholders, not measured figures. Set them from the dry run below. UserCheck's credits
are shared by every site on the account, so this site's limit is its share of them.

Production's `conf/general` is templated by Ansible in the infrastructure repository, which needs the same constants.

## What is refused

`DomainChecks::refuse()` runs where the form is validated, before anything is saved, so the person sees the message
beside the email field:

- Account join (`www/docs/user/index.php`).
- Alert sign-up (`www/docs/alert/index.php`), for people who are not signed in and are asking for an alert.
- Changing the email address on `/account` (`UpdateAccountRequest`). Keeping the current address is always allowed.

It refuses a domain whose newest result says it is disposable, or that has no mailbox (no mail server, mostly a typo
such as `gmial.com`). Relay and spam flags only record, as they can catch real people. Sign-in, existing accounts and
admin edits are not gated.

**The gate fails open.** If the live lookup fails, is throttled or is over budget, the domain's newest result of any
age decides, and with no result at all the address is let through and the domain stays unchecked. An outage or a spent
budget never stops people joining, though a brand new disposable domain can slip through until it is checked. The
records are still written after sign-up, as before, and a second lookup in the same second is throttled.

Someone refused sees "We don't accept disposable email addresses. Please use a different address." or "This email
domain can't receive email. Please check for a typo, or use a different address." Expect to hear from people on
domains UserCheck wrongly lists. There is no allow list yet: set `USERCHECK_BLOCK` to false to stop refusing while that
is sorted out, and ask for the domain to be removed with UserCheck.

## How it behaves

- A reply that is slow (over 2 seconds), throttled, malformed or an error is recorded as a failed attempt, and the
  sign-up carries on (see the gate above). Any exception in a check is swallowed, so a check can't break a sign-up.
- A lookup adds up to 2 seconds to a sign-up when UserCheck is slow.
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

Nothing changes until a key is set and the feature flag is on, so merging is safe. Before turning it on in production:

1. The privacy policy covers sending the domain, and only the domain, to UserCheck. The wording is a public position,
   so the CEO signs it off. So is refusing disposable and no-mailbox domains, so the join and alert pages should say so.
2. This site has its own UserCheck key and a limit that fits the shared credits, set from the dry run's count.
3. Run `php check-email-domains.php --dry-run` in production, and set `USERCHECK_MONTHLY_LIMIT` and
   `USERCHECK_LIVE_RESERVE` so the first run fits well inside them.

Then:

1. Set `USERCHECK_API_KEY` and the limits in `conf/general`.
2. Run `php check-email-domains.php --limit=50`, then look at the Email domain filters on the admin Users and Alerts pages.
3. Run `php check-email-domains.php` for the rest, again if it exits 1.
4. Switch the Email domain checks feature on for the site at `/admin/features.php`. From then on sign-ups are checked
   as they happen.

To stop refusing but keep recording, set `USERCHECK_BLOCK` to false. To stop checking sign-ups, switch the feature
off. To turn everything off, empty `USERCHECK_API_KEY`. Results already recorded stay and still filter.

## Not verified

The credits and per-second limit of OAF's UserCheck plan are not checked against the plan page. The CEO says the
plan has 200,000 credits across all OAF sites, and UserCheck's public API docs give 1 request a second only for the
free plan. Check the plan page before setting the limits above.
