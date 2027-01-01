<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A bill that Hansard names.
 *
 * @property int $id
 * @property string $parliament The parliament it is before, such as "federal".
 * @property string|null $source_id The parliament's own ID for it, such as "r7553", in lower case.
 * @property string $title
 * @property string $url Its page on the parliament's site.
 * @property bool $lords
 * @property string $session
 * @property string $standingprefix
 */
class Bills extends Model
{
    public const FEDERAL = 'federal';

    protected $table = 'bills';

    /**
     * The database fills these. Eloquent would use PHP's clock, which the site sets to Sydney time while MySQL runs in
     * UTC.
     *
     * @var bool
     */
    public $timestamps = false;

    protected $casts = [
        'lords' => 'bool',
    ];

    protected $fillable = [
        'parliament',
        'source_id',
        'title',
        'url',
        'lords',
        'session',
        'standingprefix',
    ];

    /**
     * The debate headings that name the bill, in either house.
     */
    public function debates(): BelongsToMany
    {
        return $this->belongsToMany(Hansard::class, 'bill_debates', 'bill_id', 'epobject_id');
    }
}
