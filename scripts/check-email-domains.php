<?php

/**
 * @file
 * Name: check-email-domains.php
 * Description: Asks UserCheck about the domain of every email address we hold that has never had a successful domain
 * check, so admins can filter users and alerts by disposable, relay, no mailbox and flagged as spam. Run it on demand,
 * for the first time before turning the key on for sign-ups, and again whenever the key or limits change.
 *
 * Usage: php check-email-domains.php --dry-run
 *        php check-email-domains.php [--limit=N]
 *
 * Run from the scripts directory. --dry-run sends nothing and does not need a key: it says how many domains are
 * waiting and how much of the monthly budget a real run would use. A real run needs USERCHECK_API_KEY in conf/general.
 * It makes one lookup a second, leaves the live reserve of the budget for sign-ups, and stops at --limit domains
 * or when the budget does. Only domains are sent, and only counts are printed, never an address or a domain.
 */

use OpenAustralia\TWFY\EmailDomains\Backfill;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;

include_once '../www/includes/easyparliament/init.php';

$options = getopt('', ['dry-run', 'limit:']);
$limit = isset($options['limit']) ? filter_var($options['limit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;

if ($limit === false) {
    fwrite(STDERR, "Usage: php check-email-domains.php --dry-run\n       php check-email-domains.php [--limit=N]\n--limit must be a whole number above 0.\n");
    exit(2);
}

$checks = DomainChecks::fromSettings();
$dry_run = isset($options['dry-run']);

if (!$dry_run && !$checks->enabled()) {
    fwrite(STDERR, "USERCHECK_API_KEY is not set in conf/general, so nothing can be checked. Use --dry-run to count.\n");
    exit(1);
}

$summary = (new Backfill())->run($checks, $limit, $dry_run);

print "Domains waiting for a first check: {$summary['unchecked']}\n";
print "Attempts left this month for checks on demand: {$summary['remaining']}\n";
if ($dry_run) {
    print "A real run would check {$summary['planned']}, at one a second.\n";
    exit(0);
}
print "Checked {$summary['checked']}, failed {$summary['failed']}, left for next time {$summary['skipped']}.\n";
exit($summary['failed'] > 0 || $summary['skipped'] > 0 ? 1 : 0);
