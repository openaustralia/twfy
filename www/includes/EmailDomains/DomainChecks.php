<?php

namespace OpenAustralia\TWFY\EmailDomains;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\EmailDomainCheck;

/**
 * Asks UserCheck (https://www.usercheck.com/) about the domain of an email address, and remembers what it said.
 *
 * Only the domain is ever sent, never the part before the @, and nothing here logs it. A domain whose newest result says
 * it is disposable, or has no mailbox, is refused at sign-up (see refusal()). The gate fails open: anything that goes
 * wrong (no key, a slow reply, the budget used up) falls back to the domain's newest result of any age, and with none
 * the sign-up goes ahead and the domain stays unchecked.
 *
 * Every attempt is a row in email_domain_checks. The newest successful row for a domain is its result, and is asked
 * for again once it is a month old. The rows in the last 31 days, failed ones too, are what the budget counts, as
 * UserCheck may charge for an attempt that failed.
 *
 * Sign-ups, alert sign-ups and email changes only check or refuse while the email domain checks feature is on (see
 * UserFeatures), for the person if they have their own setting, otherwise for the site.
 */
class DomainChecks {

    /**
     * Days a result stands before the domain is asked about again.
     */
    public const RESULT_DAYS = 28;

    /**
     * Days of attempts the monthly limit counts, never shorter than a billing month.
     */
    public const BUDGET_DAYS = 31;

    /**
     * Seconds to wait for UserCheck, for connecting and for its reply. A sign-up waits this long at most.
     */
    public const TIMEOUT_SECONDS = 2;

    /**
     * What a person is told when their address is on a disposable domain.
     */
    public const DISPOSABLE_MESSAGE = "We don't accept disposable email addresses. Please use a different address.";

    /**
     * What a person is told when their address's domain can't receive email.
     */
    public const NO_MAILBOX_MESSAGE = "This email domain can't receive email. Please check for a typo, or use a different address.";

    private const THROTTLE_KEY = 'usercheck:throttle';

    private static ?self $replacement = null;

    /**
     * @param string $apiKey
     *   The UserCheck API key. Without one nothing is sent.
     * @param string $baseUrl
     *   Where the API is, with no trailing slash.
     * @param int $monthlyLimit
     *   The most attempts to make in BUDGET_DAYS.
     * @param int $liveReserve
     *   How many of those attempts checks made on demand must leave for sign-ups.
     * @param bool $blocking
     *   Whether refusal() may refuse. False records domain checks only.
     */
    public function __construct(
      private readonly string $apiKey,
      private readonly string $baseUrl,
      private readonly int $monthlyLimit,
      private readonly int $liveReserve,
      private readonly bool $blocking = true,
    ) {
    }

    /**
     * The checker set up from conf/general. Each USERCHECK_ constant is optional.
     */
    public static function fromSettings(): self {
        return new self(
            defined('USERCHECK_API_KEY') ? (string) USERCHECK_API_KEY : '',
            rtrim(defined('USERCHECK_API_URL') ? (string) USERCHECK_API_URL : 'https://api.usercheck.com', '/'),
            defined('USERCHECK_MONTHLY_LIMIT') ? (int) USERCHECK_MONTHLY_LIMIT : 10000,
            defined('USERCHECK_LIVE_RESERVE') ? (int) USERCHECK_LIVE_RESERVE : 3000,
            defined('USERCHECK_BLOCK') ? (bool) USERCHECK_BLOCK : true,
        );
    }

    /**
     * Why an address may not be used to sign up, or null if it may.
     *
     * Refuses no one while the email domain checks feature is off. Fails open: nothing that goes wrong in here, whether
     * a missing table, a database error or a broken setting, refuses anyone. The exception is dropped, not logged, as its message can hold the address.
     *
     * @param string $email
     *   The address. Only its domain is used.
     *
     * @return string|null
     *   A message for the person, or null to let the sign-up go ahead.
     */
    public static function refuse(string $email): ?string {
        try {
            if (!self::featureOn()) {
                return null;
            }
            return (self::$replacement ?? self::fromSettings())->refusal($email);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Records the domain check for an address that has just signed up or changed to it, while the email domain checks
     * feature is on.
     *
     * Nothing that goes wrong in here may reach the caller, whether a missing table, a database error or a broken
     * setting, because a domain check never stands in the way of a sign-up. The exception is dropped, not logged, as
     * its message can hold the address.
     *
     * @param string $email
     *   The address. Only its domain is used.
     */
    public static function checkSignUp(string $email): void {
        try {
            if (self::featureOn()) {
                (self::$replacement ?? self::fromSettings())->check($email);
            }
        } catch (\Throwable) {
            // Deliberately ignored.
        }
    }

    /**
     * Whether the email domain checks feature is on for the person using the site.
     */
    private static function featureOn(): bool {
        return UserFeatures::enabledForCurrentUser(UserFeatures::EMAIL_DOMAIN_CHECKS);
    }

    /**
     * Has sign-ups use this checker instead of the one conf/general sets up. For specs, which can't change a constant.
     *
     * @param self|null $checks
     *   The checker to use, or null to go back to conf/general.
     */
    public static function useInstead(?self $checks): void {
        self::$replacement = $checks;
    }

    /**
     * The part of an email address after the last @, in lower case.
     *
     * @return string|null
     *   Null when there is no @, or what follows it can't be a domain name.
     */
    public static function domainOf(string $email): ?string {
        $at = strrpos($email, '@');
        if ($at === false) {
            return null;
        }
        $domain = mb_strtolower(trim(substr($email, $at + 1)));
        if ($domain !== '' && !preg_match('/^[a-z0-9.-]+$/', $domain) && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $domain = $ascii === false ? '' : $ascii;
        }
        return preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $domain) ? $domain : null;
    }

    /**
     * Why an address may not be used to sign up, or null if it may.
     *
     * A domain is refused when its result says it is disposable, or has no mailbox (a mail server that can't receive
     * email, which is mostly a typo). Relay and spam flags only record. When the lookup fails the domain's newest
     * result of any age decides, and with none the address is let through.
     *
     * @param string $email
     *   The address. Only its domain is used.
     *
     * @return string|null
     *   A message for the person, or null to let the sign-up go ahead.
     */
    public function refusal(string $email): ?string {
        $domain = self::domainOf($email);
        if (!$this->blocking || $domain === null || !$this->enabled()) {
            return null;
        }
        $result = $this->checkDomain($domain) ?? self::latest($domain);
        return match (true) {
            $result?->disposable === true => self::DISPOSABLE_MESSAGE,
            $result?->mx === false => self::NO_MAILBOX_MESSAGE,
            default => null,
        };
    }

    /**
     * Whether there is a key to ask with.
     */
    public function enabled(): bool {
        return $this->apiKey !== '';
    }

    /**
     * What is known about the domain of an email address, asking UserCheck first if it is due.
     *
     * @param string $email
     *   The address. Only its domain is used.
     * @param bool $live
     *   True for a sign-up, which may use the whole budget. False for a check made on demand, which leaves the live
     *   reserve alone.
     *
     * @return \OpenAustralia\TWFY\Models\EmailDomainCheck|null
     *   The domain's result, or null when it is unchecked: there is no key, the address has no usable domain, or
     *   the attempt failed, was throttled or was over budget.
     */
    public function check(string $email, bool $live = true): ?EmailDomainCheck {
        $domain = self::domainOf($email);
        return $domain === null ? null : $this->checkDomain($domain, $live);
    }

    /**
     * What is known about a domain, asking UserCheck first if it is due.
     *
     * @param string $domain
     *   A domain name, as DomainChecks::domainOf() returns it.
     * @param bool $live
     *   As for check().
     *
     * @return \OpenAustralia\TWFY\Models\EmailDomainCheck|null
     *   As for check().
     */
    public function checkDomain(string $domain, bool $live = true): ?EmailDomainCheck {
        if (!$this->enabled()) {
            return null;
        }
        if (!self::due($domain)) {
            return self::latest($domain);
        }
        return $this->claim($live) ? $this->ask($domain) : null;
    }

    /**
     * The newest successful result for a domain, however old.
     */
    public static function latest(string $domain): ?EmailDomainCheck {
        return EmailDomainCheck::checked()->where('domain', $domain)->orderByDesc('check_id')->first();
    }

    /**
     * Whether a domain has no result from the last RESULT_DAYS.
     */
    public static function due(string $domain): bool {
        return !EmailDomainCheck::checked()
          ->where('domain', $domain)
          ->where('checked_at', '>=', DB::raw('NOW() - INTERVAL ' . self::RESULT_DAYS . ' DAY'))
          ->exists();
    }

    /**
     * Attempts made in the last BUDGET_DAYS, failed ones included.
     */
    public function used(): int {
        return EmailDomainCheck::where('checked_at', '>=', DB::raw('NOW() - INTERVAL ' . self::BUDGET_DAYS . ' DAY'))->count();
    }

    /**
     * Attempts left before a check made on demand has to stop, or before a live one does.
     */
    public function remaining(bool $live): int {
        return max($this->monthlyLimit - ($live ? 0 : $this->liveReserve) - $this->used(), 0);
    }

    /**
     * Whether an attempt may go ahead now: inside the budget, and not within a second of the last one anywhere.
     *
     * The throttle is Cache::add(), which only one process wins in each second, so it holds across web processes.
     */
    public function claim(bool $live): bool {
        return $this->remaining($live) > 0 && Cache::add(self::THROTTLE_KEY, 1, 1);
    }

    /**
     * Asks UserCheck about a domain and records what happened.
     */
    private function ask(string $domain): ?EmailDomainCheck {
        $verdict = $this->lookup($domain);
        $row = EmailDomainCheck::create([
            'domain' => $domain,
            'outcome' => $verdict === null ? EmailDomainCheck::FAILED : EmailDomainCheck::CHECKED,
            'checked_at' => DB::raw('NOW()'),
        ] + ($verdict ?? []));
        return $verdict === null ? null : $row;
    }

    /**
     * UserCheck's answer for a domain, as the columns it fills.
     *
     * @return array<string, bool|null>|null
     *   Null when there was no usable answer, whatever the reason. The exception is dropped on purpose: its message
     *   holds the address we asked about, and no log line may carry it.
     */
    private function lookup(string $domain): ?array {
        try {
            $response = Http::withToken($this->apiKey)
              ->acceptJson()
              ->withUserAgent('OpenAustralia.org.au')
              ->connectTimeout(self::TIMEOUT_SECONDS)
              ->timeout(self::TIMEOUT_SECONDS)
              ->get($this->baseUrl . '/domain/' . rawurlencode($domain));
        } catch (\Throwable) {
            return null;
        }

        $body = $response->successful() ? $response->json() : null;
        if (!is_array($body) || !is_bool($body['disposable'] ?? null)) {
            return null;
        }

        $flag = fn (string $name): ?bool => is_bool($body[$name] ?? null) ? $body[$name] : null;
        return [
            'disposable' => $body['disposable'],
            'relay_domain' => $flag('relay_domain'),
            'mx' => $flag('mx'),
            'spam' => $flag('spam'),
            'blocklisted' => $flag('blocklisted'),
        ];
    }

}
