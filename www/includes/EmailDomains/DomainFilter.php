<?php

namespace OpenAustralia\TWFY\EmailDomains;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use OpenAustralia\TWFY\Models\EmailDomainCheck;

/**
 * What the admin pages let people filter users and alerts by: the newest successful domain check for the domain of
 * their email address, of any age.
 *
 * The domain is taken from the address in SQL, as users and alerts hold no domain column. A check stays here for as long
 * as it is the newest, so a domain checked once stays in its filter without being asked about again.
 */
class DomainFilter {

    /**
     * The filters, by the value of the domain query parameter, with the label each is shown under.
     */
    public const FILTERS = [
        'disposable' => 'Disposable',
        'relay' => 'Relay',
        'no-mailbox' => 'No mailbox',
        'spam' => 'Flagged as spam',
        'unchecked' => 'Unchecked',
    ];

    /**
     * The verdict column each filter looks at, for those that look at one.
     */
    private const COLUMNS = [
        'disposable' => ['disposable', 1],
        'relay' => ['relay_domain', 1],
        'no-mailbox' => ['mx', 0],
        'spam' => ['spam', 1],
    ];

    /**
     * The filter in a query string, or '' for none or one we don't have.
     *
     * @param array<string, mixed> $query
     *   The query string, such as $_GET.
     */
    public static function fromQuery(array $query): string {
        $filter = $query['domain'] ?? '';
        return is_string($filter) && isset(self::FILTERS[$filter]) ? $filter : '';
    }

    /**
     * Narrows a query on users or alerts to those whose email domain passes a filter.
     *
     * @param \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model> $query
     *   The query. Its table must have an email column.
     * @param string $filter
     *   A key of FILTERS. Anything else leaves the query alone.
     *
     * @return \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>
     *   The same query.
     */
    public static function apply(Builder $query, string $filter): Builder {
        if (!isset(self::FILTERS[$filter])) {
            return $query;
        }

        $email = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn('email'));
        $domain = "SUBSTRING_INDEX(LOWER($email), '@', -1)";

        if ($filter === 'unchecked') {
            return $query->whereNotExists(fn (QueryBuilder $check) => $check
              ->selectRaw('1')
              ->from('email_domain_checks as c')
              ->whereRaw("c.domain = $domain")
              ->where('c.outcome', EmailDomainCheck::CHECKED));
        }

        [$column, $value] = self::COLUMNS[$filter];
        return $query->whereExists(fn (QueryBuilder $check) => $check
          ->selectRaw('1')
          ->from('email_domain_checks as c')
          ->whereRaw("c.domain = $domain")
          ->where('c.outcome', EmailDomainCheck::CHECKED)
          ->where("c.$column", $value)
          ->whereRaw('c.check_id = (SELECT MAX(n.check_id) FROM email_domain_checks AS n WHERE n.domain = c.domain AND n.outcome = ?)', [EmailDomainCheck::CHECKED]));
    }

    /**
     * What UserCheck found for the domain of each address, for a column on an admin page.
     *
     * @param iterable<string> $emails
     *   The addresses.
     *
     * @return array<string, string>
     *   For each address in lower case, the flags found joined with commas ('Disposable, flagged as spam'), '' for a
     *   domain with none, or 'Not checked' for a domain that has never had a successful check.
     */
    public static function labels(iterable $emails): array {
        $domains = [];
        foreach ($emails as $email) {
            $domains[strtolower($email)] = DomainChecks::domainOf($email);
        }

        $checks = EmailDomainCheck::checked()
          ->whereIn('domain', array_filter(array_unique($domains)))
          ->whereRaw('check_id = (SELECT MAX(n.check_id) FROM email_domain_checks AS n WHERE n.domain = email_domain_checks.domain AND n.outcome = ?)', [EmailDomainCheck::CHECKED])
          ->get()
          ->keyBy('domain');

        $labels = [];
        foreach ($domains as $email => $domain) {
            $check = $domain === null ? null : $checks->get($domain);
            $labels[$email] = $check === null ? 'Not checked' : self::describe($check);
        }
        return $labels;
    }

    /**
     * The flags a result has, as a sentence fragment.
     */
    private static function describe(EmailDomainCheck $check): string {
        $found = array_values(array_filter([
            $check->disposable ? 'Disposable' : null,
            $check->relay_domain ? 'Relay' : null,
            $check->mx === false ? 'No mailbox' : null,
            $check->spam ? 'Flagged as spam' : null,
        ]));
        return implode(', ', array_map(fn (string $label, int $position): string => $position === 0 ? $label : lcfirst($label), $found, array_keys($found)));
    }

}
