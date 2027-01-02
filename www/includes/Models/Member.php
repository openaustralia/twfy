<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as SupportCollection;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\MemberOrder;
use OpenAustralia\TWFY\Parliament\Houses;
use OpenAustralia\TWFY\Parliament\MemberHouse;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * Eloquent model for the `member` table.
 *
 * Notes on the legacy schema:
 *   - The table name is singular (`member`), not Eloquent's pluralised default.
 *   - `member_id` is the primary key but is NOT auto-increment; values are
 *     assigned externally by the import scripts.
 *   - `created_at` / `updated_at` are managed by Eloquent. The legacy
 *     `lastupdate` column (MySQL `ON UPDATE CURRENT_TIMESTAMP`) is left in
 *     place for compatibility with existing code paths.
 */
class Member extends Model
{
    /**
     * The end date of a term or office that is still running.
     */
    public const NO_END_DATE = '9999-12-31';

    /**
     * The party codes that stand for a presiding office, with that office and its house.
     */
    private const PRESIDING_OFFICERS = [
        'SPK' => ['Speaker', House::Representatives],
        'CWM' => ['Deputy Speaker', House::Representatives],
        'DCWM' => ['Deputy Speaker', House::Representatives],
        'PRES' => ['President', House::Senate],
        'DPRES' => ['Deputy President', House::Senate],
    ];

    /**
     * @var string
     */
    protected $table = 'member';

    /**
     * @var string
     */
    protected $primaryKey = 'member_id';

    /**
     * `member_id` is assigned by the loader, not by AUTO_INCREMENT.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * @var string
     */
    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'member_id',
        'house',
        'first_name',
        'last_name',
        'constituency',
        'party',
        'entered_house',
        'left_house',
        'entered_reason',
        'left_reason',
        'person_id',
        'title',
        'dob',
    ];

    /**
     * @var array<string,string>
     */
    protected $casts = [
        'house' => 'int',
        'person_id' => 'int',
        'entered_house' => 'date',
        'left_house' => 'date',
        'dob' => 'date',
        'lastupdate' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Defines the relationship to the Memberinfo model.
     *
     * @return HasMany
     *                 Related member info rows.
     */
    public function info(): HasMany
    {
        return $this->hasMany(Memberinfo::class, 'member_id', 'member_id');
    }

    /**
     * The offices this member's person holds now.
     *
     * @return HasMany
     *                 Office rows with no end date.
     */
    public function currentOffices(): HasMany
    {
        return $this->hasMany(Moffice::class, 'person', 'person_id')
            ->current()
            ->orderBy('moffice_id');
    }

    /**
     * Everything said in this term.
     *
     * @return HasMany
     *                 Hansard rows.
     */
    public function speeches(): HasMany
    {
        return $this->hasMany(Hansard::class, 'speaker_id', 'member_id');
    }

    /**
     * The house this term is in, federal or state.
     */
    public function memberHouse(): MemberHouse
    {
        return Houses::for($this->house);
    }

    /**
     * Terms in one house.
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @param  MemberHouse  $house
     *                              The house.
     * @return Builder<Member>
     *                         The same query, limited to that house.
     */
    public function scopeInHouse(Builder $query, MemberHouse $house): Builder
    {
        return $query->where('house', $house->number());
    }

    /**
     * Terms in any of several houses.
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @param  array<MemberHouse>  $houses
     *                                      The houses.
     * @return Builder<Member>
     *                         The same query, limited to those houses.
     */
    public function scopeInHouses(Builder $query, array $houses): Builder
    {
        return $query->whereIn('house', array_map(fn (MemberHouse $house): int => $house->number(), $houses));
    }

    /**
     * Terms in the Australian Parliament, so not in a state parliament.
     *
     * Use this wherever a lookup means federal members and has no house of its own, as state members share the table
     * and some electorate names, such as Newcastle, belong to both.
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @return Builder<Member>
     *                         The same query, limited to the federal houses.
     */
    public function scopeFederal(Builder $query): Builder
    {
        return $query->whereIn('house', array_column(House::cases(), 'value'));
    }

    /**
     * Terms that cover a date, counting the days they start and end.
     *
     * A term that ends on a date and one that starts the same day, as when a member changes party, both cover it.
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @param  string  $date
     *                        The date, as YYYY-MM-DD.
     * @return Builder<Member>
     *                         The same query, limited to terms that cover the date.
     */
    public function scopeCoveringDate(Builder $query, string $date): Builder
    {
        return $query->where('entered_house', '<=', $date)->where('left_house', '>=', $date);
    }

    /**
     * Terms still running: those ending on the latest date in the table, which is 9999-12-31 while members sit.
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @return Builder<Member>
     *                         The same query, limited to running terms.
     */
    public function scopeSitting(Builder $query): Builder
    {
        return $query->where('left_house', static::query()->max('left_house'));
    }

    /**
     * Terms of people called by a name given as one string, such as "jane van example".
     *
     * With three or more words, the second may end the first name or start the last name, so this tries both.
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @param  string  $name
     *                        The first and last names, separated by a space.
     * @return Builder<Member>
     *                         The same query, limited to that name. A single word matches nobody.
     */
    public function scopeNamed(Builder $query, string $name): Builder
    {
        $words = explode(' ', $name, 3);
        if (count($words) < 2) {
            return $query->whereIn('member_id', []);
        }
        if (count($words) === 2) {
            return $query->where('first_name', $words[0])->where('last_name', $words[1]);
        }

        [$first, $middle, $last] = $words;

        return $query->where(fn (Builder $either) => $either
            ->where(fn (Builder $split) => $split->where('first_name', "$first $middle")->where('last_name', $last))
            ->orWhere(fn (Builder $split) => $split->where('first_name', $first)->where('last_name', "$middle $last")));
    }

    /**
     * Whether this term is still running. One saved with an unknown end keeps the open end date, but nothing says the
     * person is still sitting, so it is not.
     */
    public function isSitting(): bool
    {
        return $this->left_house->toDateString() === self::NO_END_DATE && $this->left_reason !== 'unknown';
    }

    /**
     * Whether the party code names a presiding office, such as Speaker.
     */
    public function isPresidingOfficer(): bool
    {
        return isset(self::PRESIDING_OFFICERS[$this->party]);
    }

    /**
     * Whether the start is not known: the table's placeholder of 1 January 1000, which a member starts with until their
     * dates are filled in.
     */
    public function enteredDateUnknown(): bool
    {
        return $this->entered_house->year === 1000;
    }

    /**
     * Whether the start is only known to the year. Some Senate terms are stored as 1 January.
     */
    public function enteredYearOnly(): bool
    {
        return $this->house === House::Senate->value && $this->entered_house->format('m-d') === '01-01';
    }

    /**
     * The term of whoever sits for an electorate or state, or else of whoever left it last, in either federal house or
     * one.
     */
    public static function latestInElectorate(string $electorate, ?House $house = null): ?self
    {
        return static::query()
            ->where('constituency', $electorate)
            ->when($house, fn (Builder $query): Builder => $query->inHouse($house), fn (Builder $query): Builder => $query->federal())
            ->orderByDesc('left_house')
            ->first();
    }

    /**
     * A person's latest term.
     */
    public static function latestForPerson(int $personId): ?self
    {
        return static::query()->where('person_id', $personId)->orderByDesc('entered_house')->first();
    }

    /**
     * Terms with every word of a search in the first name, last name or electorate or state.
     *
     * Words are plain text, such as "gonçalves", and match the entities the columns store, such as "Gon&ccedil;alves".
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @param  string  $search
     *                          The words to look for, in any order. Blank matches everyone.
     * @return Builder<Member>
     *                         The same query, limited to terms that match every word.
     */
    public function scopeMatching(Builder $query, string $search): Builder
    {
        foreach (preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            // A search word is not a pattern, so % and _ match themselves.
            $patterns = array_map(fn (string $form): string => '%'.addcslashes($form, '\\%_').'%', StoredText::encodings($word));
            $query->where(function (Builder $any) use ($patterns): void {
                foreach (['first_name', 'last_name', 'constituency'] as $column) {
                    foreach ($patterns as $pattern) {
                        $any->orWhere($column, 'like', $pattern);
                    }
                }
            });
        }

        return $query;
    }

    /**
     * Terms for one party.
     *
     * @param  Builder<Member>  $query
     *                                  The query to narrow.
     * @param  string  $party
     *                         The party as stored.
     * @return Builder<Member>
     *                         The same query, limited to that party.
     */
    public function scopeOfParty(Builder $query, string $party): Builder
    {
        return $query->where('party', $party);
    }

    /**
     * The members sitting in a house, one per person, with what a list shows about them. A term whose end is unknown
     * is left out, as nothing says the person is still sitting.
     *
     * @param  MemberHouse  $house
     *                              The house.
     * @param  MemberOrder  $order
     *                              How to sort them.
     * @param  string  $search
     *                          Words every member must match, if any.
     * @param  string|null  $party
     *                              The one party to show, if any.
     * @return Collection<int, Member>
     *                                 The members, in order.
     */
    public static function sittingList(MemberHouse $house, MemberOrder $order, string $search = '', ?string $party = null): Collection
    {
        $query = static::query()
            ->inHouse($house)
            ->sitting()
            ->where('left_reason', '!=', 'unknown')
            ->matching($search)
            ->when($party !== null, fn (Builder $query): Builder => $query->ofParty($party))
            ->with('currentOffices');
        foreach ($order->columns() as $column) {
            $query->orderBy($column);
        }

        return $query->get()->unique('person_id')->values();
    }

    /**
     * The members sitting in several houses, found together, without the offices that sittingList() loads.
     *
     * @param  array<MemberHouse>  $houses
     *                                      The houses.
     * @return SupportCollection<int, Collection<int, Member>>
     *                                                         Each house's members in order of last name, by house number.
     */
    public static function sittingByHouse(array $houses): SupportCollection
    {
        $query = static::query()
            ->inHouses($houses)
            ->sitting()
            ->where('left_reason', '!=', 'unknown');
        foreach (MemberOrder::LastName->columns() as $column) {
            $query->orderBy($column);
        }

        return $query->get()->groupBy('house')->map(fn (Collection $members): Collection => $members->unique('person_id')->values())->toBase();
    }

    /**
     * The parties of the members sitting in a house, A to Z. A presiding officer's code names their office, not a party, and
     * a member whose party is not recorded has none.
     *
     * @return SupportCollection<int, string>
     *                                        Party names.
     */
    public static function sittingParties(MemberHouse $house): SupportCollection
    {
        return static::query()
            ->inHouse($house)
            ->sitting()
            ->where('left_reason', '!=', 'unknown')
            ->whereNotIn('party', array_keys(self::PRESIDING_OFFICERS))
            ->where('party', '!=', '')
            ->distinct()
            ->orderBy('party')
            ->pluck('party');
    }

    /**
     * The name, ready to show, with any title such as "Ms Jane Citizen" for the Australian Parliament. State members
     * are shown without one, as federal members are.
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(function (): string {
            $title = $this->memberHouse()->state() === null ? $this->title : '';

            return StoredText::decode(trim($title.' '.$this->first_name.' '.$this->last_name));
        });
    }

    /**
     * The address of this person's photo for a round avatar, the larger one if there are two, if there is one.
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => find_rep_image($this->person_id)[0]);
    }

    /**
     * The first letters of the first and last names, such as "GP", for a person with no photo.
     */
    protected function initials(): Attribute
    {
        return Attribute::get(fn (): string => mb_strtoupper(mb_substr($this->display_first_name, 0, 1).mb_substr($this->display_last_name, 0, 1)));
    }

    /**
     * The first and last names without a title, ready to show.
     */
    protected function shortName(): Attribute
    {
        return Attribute::get(fn (): string => "$this->display_first_name $this->display_last_name");
    }

    // The columns keep their stored form, which lookups and addresses use. These are for showing them.

    /**
     * The first name, ready to show.
     */
    protected function displayFirstName(): Attribute
    {
        return Attribute::get(fn (): string => StoredText::decode($this->first_name));
    }

    /**
     * The last name, ready to show.
     */
    protected function displayLastName(): Attribute
    {
        return Attribute::get(fn (): string => StoredText::decode($this->last_name));
    }

    /**
     * The electorate or state, ready to show.
     */
    protected function displayConstituency(): Attribute
    {
        return Attribute::get(fn (): string => StoredText::decode($this->constituency));
    }

    /**
     * The party, or "-" for a presiding officer, whose party code names their office instead.
     */
    protected function partyLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->isPresidingOfficer() ? '-' : (string) $this->party);
    }

    /**
     * The party, or the office a presiding officer's party code stands for.
     */
    protected function partyName(): Attribute
    {
        return Attribute::get(fn (): string => self::PRESIDING_OFFICERS[$this->party][0] ?? (string) $this->party);
    }

    /**
     * The positions held now, as a list of descriptions, with any presiding office first.
     */
    protected function positions(): Attribute
    {
        return Attribute::get(function (): array {
            $positions = $this->currentOffices->pluck('description')->filter()->values()->all();
            if ($this->isPresidingOfficer()) {
                [$office, $house] = self::PRESIDING_OFFICERS[$this->party];
                array_unshift($positions, "$office, {$house->title()}");
            }

            return $positions;
        });
    }

    /**
     * The address of this member's profile. Titles are left out, as the profile is found by name.
     */
    protected function profileUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->memberHouse()->profileUrl($this));
    }

    /**
     * The address of this person's small photo, if there is one.
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => find_rep_image($this->person_id, true)[0]);
    }
}
