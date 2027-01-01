<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A permanent person id, such as au.org.openaustralia.person.{uuid}, and the person_id it stands for.
 *
 * hansard:load-person-guids replaces every row with the parser's files, so nothing else should write here.
 *
 * @property string $guid
 * @property int $person_id
 * @property string|null $replaced_by The id to use instead, when this one has been replaced.
 */
class PersonGuid extends Model
{
    public const PREFIX = 'au.org.openaustralia.person.';

    protected $table = 'person_guids';

    protected $primaryKey = 'guid';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'guid',
        'person_id',
        'replaced_by',
    ];

    protected $casts = [
        'person_id' => 'int',
    ];
}
