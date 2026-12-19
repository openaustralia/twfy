<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A key phrase of one house's sitting day, as TextRank found it in the day's speeches and headings.
 *
 * @property int $id
 * @property int $major
 *   The house's hansard.major number.
 * @property \Illuminate\Support\Carbon $hdate
 *   The sitting day.
 * @property string $phrase
 *   The phrase in lower case, which is how it is matched across days.
 * @property string $label
 *   The phrase as it was most often written that day.
 * @property float $score
 *   Its TextRank score on the day.
 * @property int $occurrences
 *   How many times it was said that day.
 */
class SittingDayPhrase extends Model {

    protected $table = 'sitting_day_phrases';

    protected $fillable = [
        'major',
        'hdate',
        'phrase',
        'label',
        'score',
        'occurrences',
    ];

    protected $casts = [
        'hdate' => 'date',
        'score' => 'float',
        'occurrences' => 'integer',
    ];

}
