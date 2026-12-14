<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * EmailDomainCheck Eloquent model.
 *
 * One attempt to ask UserCheck about an email domain. A 'failed' attempt has no verdict columns.
 *
 * @property int $check_id
 * @property string $domain
 * @property string $outcome
 * @property bool|null $disposable
 * @property bool|null $relay_domain
 * @property bool|null $mx
 * @property bool|null $spam
 * @property bool|null $blocklisted
 * @property string $checked_at
 */
class EmailDomainCheck extends Model {

    public const CHECKED = 'checked';

    public const FAILED = 'failed';

    public $timestamps = false;

    protected $table = 'email_domain_checks';

    protected $primaryKey = 'check_id';

    protected $fillable = [
        'domain',
        'outcome',
        'disposable',
        'relay_domain',
        'mx',
        'spam',
        'blocklisted',
        'checked_at',
    ];

    protected $casts = [
        'disposable' => 'boolean',
        'relay_domain' => 'boolean',
        'mx' => 'boolean',
        'spam' => 'boolean',
        'blocklisted' => 'boolean',
    ];

    /**
     * Only the attempts that got an answer, which is where results come from.
     *
     * @param \Illuminate\Database\Eloquent\Builder<EmailDomainCheck> $query
     *   The query to narrow.
     *
     * @return \Illuminate\Database\Eloquent\Builder<EmailDomainCheck>
     *   The same query, limited to attempts that got an answer.
     */
    public function scopeChecked(Builder $query): Builder {
        return $query->where('outcome', self::CHECKED);
    }

}
