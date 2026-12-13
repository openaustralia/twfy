<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use OpenAustralia\TWFY\Enums\HansardType;

/**
 * Hansard Eloquent model.
 *
 * Maps to the hansard table containing parliamentary speech/debate records.
 *
 * @property int $epobject_id
 * @property string|null $gid
 * @property int $htype
 * @property int $speaker_id
 * @property int $major
 * @property int $section_id
 * @property int $subsection_id
 * @property int $hpos
 * @property string $hdate
 * @property string|null $htime
 * @property string $source_url
 * @property int|null $minor
 * @property string|null $created
 * @property string|null $modified
 * @property bool|null $proof True means the row comes from a proof (draft) Hansard, so the text is NOT final.
 *   False means the Parliament has published the final version. Null means we do not know yet.
 */
class Hansard extends Model {

    protected $table = 'hansard';

    protected $primaryKey = 'epobject_id';

    // Primary key is not auto-increment.
    public $incrementing = false;

    public $timestamps = true;

    // Cast date fields.
    protected $casts = [
        'hdate' => 'date',
        'created' => 'datetime',
        'modified' => 'datetime',
        // A true proof value means the Parliament has not published the final text yet.
        'proof' => 'boolean',
    ];

    // Fillable fields for mass assignment.
    protected $fillable = [
        'epobject_id',
        'gid',
        'htype',
        'speaker_id',
        'major',
        'section_id',
        'subsection_id',
        'hpos',
        'hdate',
        'htime',
        'source_url',
        'minor',
        'created',
        'modified',
        'proof',
    ];

    /**
     * One house's items on a sitting day.
     *
     * @param \Illuminate\Database\Eloquent\Builder<\OpenAustralia\TWFY\Models\Hansard> $query
     *   The query.
     * @param int $major
     *   The house's hansard.major number.
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     */
    public function scopeOnDay(Builder $query, int $major, string $date): Builder {
        return $query->where('major', $major)->whereDate('hdate', $date);
    }

    /**
     * The kind of item it is.
     */
    protected function type(): Attribute {
        return Attribute::get(fn (): HansardType => HansardType::from($this->htype));
    }

    /**
     * What to use as the item's id on a page: the end of its gid, such as "2026-11-19.3.2".
     */
    protected function anchor(): Attribute {
        return Attribute::get(fn (): string => Str::afterLast((string) $this->gid, '/'));
    }

    /**
     * The number of the topic it belongs to in its day, from 1: the middle part of its gid, "3" in "2026-11-19.3.2".
     */
    protected function topic(): Attribute {
        return Attribute::get(fn (): int => (int) (explode('.', $this->anchor)[1] ?? 0));
    }

    /**
     * The text of the item.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     *   The relationship.
     */
    public function epobject(): BelongsTo {
        return $this->belongsTo(Epobject::class, 'epobject_id', 'epobject_id');
    }

    /**
     * The member who spoke, for an item with a speaker.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     *   The relationship.
     */
    public function speaker(): BelongsTo {
        return $this->belongsTo(Member::class, 'speaker_id', 'member_id');
    }

}
