<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One of the themes of a house's debates in a month: a phrase said far more that month than in the year before.
 *
 * @property int $id
 * @property int $major
 *   The house's hansard.major number.
 * @property \Illuminate\Support\Carbon $month
 *   The first day of the month.
 * @property int $rank
 *   Its place in the month's themes, from 1.
 * @property string $phrase
 *   The phrase in lower case.
 * @property string $label
 *   The phrase as it was most often written.
 * @property float $score
 *   How far it stood out.
 * @property int $sitting_days
 *   How many of the month's sitting days it was a key phrase of.
 */
class DebateTheme extends Model {

    protected $table = 'debate_themes';

    protected $fillable = [
        'major',
        'month',
        'rank',
        'phrase',
        'label',
        'score',
        'sitting_days',
    ];

    protected $casts = [
        'month' => 'date',
        'rank' => 'integer',
        'score' => 'float',
        'sitting_days' => 'integer',
    ];

}
