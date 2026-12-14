<?php

namespace OpenAustralia\TWFY\EmailDomains;

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Models\EmailDomainCheck;

/**
 * Domain checks for the addresses we already hold, run on demand by scripts/check-email-domains.php.
 *
 * It looks at domains, never addresses, and it leaves the live reserve of the budget for sign-ups.
 */
class Backfill {

    /**
     * How many times to wait a second and try again when another process holds the one lookup a second, before giving
     * up on a domain for this run.
     */
    private const THROTTLE_RETRIES = 3;

    /**
     * The domains of users and alerts that have never had a successful domain check.
     *
     * The domain is the text after the last @, taken in SQL because Eloquent has no way to say it across two tables,
     * so reading every address into PHP to find the domains would be the alternative.
     *
     * @return list<string>
     *   Each domain once, in lower case, in alphabetical order.
     */
    public function unchecked(): array {
        $domain = "SUBSTRING_INDEX(LOWER(%s), '@', -1)";
        $users = DB::table('users')->selectRaw(sprintf("$domain AS domain", 'email'))->where('email', 'like', '%@%');
        $alerts = DB::table('alerts')->selectRaw(sprintf("$domain AS domain", 'email'))->where('email', 'like', '%@%');

        $all = DB::query()->fromSub($users->union($alerts), 'held')
          ->whereNotExists(fn ($query) => $query->selectRaw('1')
            ->from('email_domain_checks')
            ->whereColumn('email_domain_checks.domain', 'held.domain')
            ->where('email_domain_checks.outcome', EmailDomainCheck::CHECKED))
          ->orderBy('held.domain')
          ->pluck('held.domain');

        return $all
          ->filter(fn (string $each): bool => DomainChecks::domainOf("x@$each") === $each)
          ->values()
          ->all();
    }

    /**
     * Checks the unchecked domains, one lookup a second, until they or the budget run out.
     *
     * @param \OpenAustralia\TWFY\EmailDomains\DomainChecks $checks
     *   The checker. Without a key nothing is sent, dry run or not.
     * @param int|null $limit
     *   The most domains to check in this run, or null for as many as the budget allows.
     * @param bool $dryRun
     *   True to count what a run would do and send nothing.
     * @param callable|null $pause
     *   Called with a number of seconds to wait. Defaults to sleep(), and specs pass their own.
     *
     * @return array{unchecked: int, planned: int, checked: int, failed: int, skipped: int, remaining: int}
     *   The domains waiting, how many this run would or did attempt, how many got a result, how many failed, how
     *   many were left because the throttle or budget stopped them, and the attempts left for checks on demand.
     */
    public function run(DomainChecks $checks, ?int $limit = null, bool $dryRun = false, ?callable $pause = null): array {
        $pause ??= fn (int $seconds) => sleep($seconds);
        $domains = $this->unchecked();
        $remaining = $checks->remaining(false);
        $planned = $checks->enabled() || $dryRun ? min(count($domains), $limit ?? PHP_INT_MAX, $remaining) : 0;
        $summary = ['unchecked' => count($domains), 'planned' => $planned, 'checked' => 0, 'failed' => 0, 'skipped' => 0];

        if (!$dryRun && $checks->enabled()) {
            foreach (array_slice($domains, 0, $planned) as $domain) {
                $summary[$this->attempt($checks, $domain, $pause)]++;
            }
        }

        return $summary + ['remaining' => $checks->remaining(false)];
    }

    /**
     * Makes one lookup, waiting out the throttle if another process holds it.
     *
     * @return string
     *   'checked', 'failed' or 'skipped' (the throttle or budget never let it go ahead).
     */
    private function attempt(DomainChecks $checks, string $domain, callable $pause): string {
        for ($try = 0; $try <= self::THROTTLE_RETRIES; $try++) {
            $before = $checks->used();
            $result = $checks->checkDomain($domain, live: false);
            if ($result !== null) {
                return 'checked';
            }
            if ($checks->used() > $before) {
                return 'failed';
            }
            if ($checks->remaining(false) === 0) {
                break;
            }
            $pause(1);
        }
        return 'skipped';
    }

}
