<?php

namespace OpenAustralia\TWFY\States;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\Memberinfo;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * The member rows of one state parliament, keyed by the id its Hansard prints for each member.
 *
 * The member_id and person_id twfy stores come from that id, in the state's own range far above the federal ones (see
 * State::idOffset()), so loading the same day again finds the same rows. A person has a member_id for each period in
 * a chamber: the id times ten plus a digit from 1 to 9, 1 for a first period in the lower house, 2 for a first period
 * in the upper house, and 3 to 9 for later periods. WA ids already have a trailing zero for this digit.
 */
class StateMembers
{
    /**
     * The date member.entered_house holds when it is not known, which is the column's default.
     */
    private const UNKNOWN_ENTERED = '1000-01-01';

    /**
     * The date member.left_house holds for someone still in the chamber.
     */
    private const STILL_IN_OFFICE = '9999-12-31';

    /**
     * Gives the loader the people who are the same person in another parliament.
     *
     * @param  State  $state
     *                        The state.
     * @param  array<int, int>  $links
     *                                  The person_id each linked member keeps, by the state's member id. Everyone else gets the id made from theirs.
     */
    public function __construct(private readonly State $state, private readonly array $links = []) {}

    /**
     * The member_id of a member's first period in a chamber.
     */
    public static function memberId(State $state, int $stateId, StateChamber $chamber): int
    {
        return self::memberIdRange($state, $stateId)[0] + array_search($chamber, $state->chambers(), true);
    }

    /**
     * The person_id made from a member's id, which is the one they have unless they are linked to someone.
     */
    public static function personId(State $state, int $stateId): int
    {
        return $state->idOffset() + $stateId;
    }

    /**
     * WA register ids reserve their final digit for period numbering in twfy.
     */
    public static function validStateId(State $state, int $id): bool
    {
        // Each state has one million member IDs. Other states multiply by ten before adding the period.
        return $id > 0 && ($state === State::WesternAustralia ? $id < 1000000 && $id % 10 === 0 : $id < 100000);
    }

    /**
     * The member_ids a member's rows may have.
     *
     * @return array{int, int}
     *                         The lowest and highest.
     */
    public static function memberIdRange(State $state, int $stateId): array
    {
        $base = $state->idOffset() + ($state === State::WesternAustralia ? $stateId : $stateId * 10);

        return [$base + 1, $base + 9];
    }

    /**
     * The state's own id of the member a member_id belongs to.
     */
    public static function stateIdOfMember(State $state, int $memberId): int
    {
        $id = intdiv($memberId - $state->idOffset(), 10);

        return $state === State::WesternAustralia ? $id * 10 : $id;
    }

    /**
     * The person_id a member's rows are stored under, or null when they have none.
     */
    public static function storedPersonId(State $state, int $stateId): ?int
    {
        if (! self::validStateId($state, $stateId)) {
            return null;
        }

        return Member::whereBetween('member_id', self::memberIdRange($state, $stateId))->value('person_id');
    }

    /**
     * The person_id a member is stored under: the one they are linked to, or else the one made from their id.
     */
    public function personIdFor(int $stateId): int
    {
        return $this->links[$stateId] ?? self::personId($this->state, $stateId);
    }

    /**
     * A member's rows, whatever person they are stored under, as a query.
     *
     * @return Builder<Member>
     *                         The query, with the latest term first.
     */
    private function terms(int $stateId): Builder
    {
        if (! self::validStateId($this->state, $stateId)) {
            throw new StateImportException("Invalid {$this->state->value} id $stateId");
        }

        return Member::whereBetween('member_id', self::memberIdRange($this->state, $stateId))->orderByDesc('entered_house');
    }

    /**
     * Whether the members files have a row for a member that covers a sitting day. A row ensure() made doesn't count: it
     * has no start date and no party.
     */
    public function covers(int $stateId, string $date): bool
    {
        return $this->terms($stateId)
            ->coveringDate($date)
            ->whereNot(fn (Builder $made): Builder => $made->where('entered_house', self::UNKNOWN_ENTERED)->where('party', ''))
            ->exists();
    }

    /**
     * Saves a member from the members files, replacing what is stored for them.
     */
    public function save(StateStint $stint): Member
    {
        $member = Member::firstOrNew(['member_id' => $stint->memberId]);
        $member->fill([
            'house' => $stint->chamber->number(),
            'person_id' => $this->personIdFor($stint->stateId),
            'title' => $stint->title,
            'first_name' => $stint->first,
            'last_name' => $stint->last,
            'constituency' => $stint->electorate,
            'party' => $stint->party,
            'entered_house' => $stint->entered ?? self::UNKNOWN_ENTERED,
            'left_house' => $stint->left ?? self::STILL_IN_OFFICE,
            'entered_reason' => $stint->enteredReason,
            'left_reason' => $stint->leftReason,
            'dob' => $stint->dob,
        ])->save();

        return $member;
    }

    /**
     * Returns the member_id to give a speaker's speech on a sitting day, making a row if the speaker has none.
     *
     * A person has a row for each period, so it is the one that covers the day, and the later one on a day a period
     * ends and the next begins. A member already stored is left as it is, as the files are where names and dates are
     * kept, and one whose rows do not cover the day gets their latest row. A speaker with no row at all gets one from
     * the name the Hansard prints, with their end unknown, until someone adds them to the files.
     *
     * @param  int  $stateId
     *                        The state's member id.
     * @param  array{title: string, first: string, last: string}  $name
     *                                                                   The name the Hansard prints.
     * @param  string  $electorate
     *                              The electorate or region, or an empty string when the Hansard gave none.
     * @param  StateChamber  $chamber
     *                                 The chamber that sat.
     * @param  string  $date
     *                        The sitting date, as YYYY-MM-DD.
     */
    public function ensure(int $stateId, array $name, string $electorate, StateChamber $chamber, string $date): int
    {
        $person = $this->terms($stateId);
        $stored = (clone $person)->coveringDate($date)->first() ?? $person->first();
        if ($stored !== null) {
            return $stored->member_id;
        }

        return $this->save(new StateStint(self::memberId($this->state, $stateId, $chamber), $stateId, $chamber, $name['title'], $name['first'], $name['last'], $electorate, '', null, 'unknown', null, 'unknown'))->member_id;
    }

    /**
     * Marks every row of the state that is not in the files and counts as sitting as ending unknown.
     *
     * @param  list<int>  $memberIds
     *                                The member_ids the files gave.
     * @return int
     *             How many rows were changed.
     */
    public function markUnlisted(array $memberIds): int
    {
        return $this->unlistedQuery($memberIds)
            ->where('left_reason', 'still_in_office')
            ->update(['left_reason' => 'unknown']);
    }

    /**
     * The state's rows that are not in the files, split by whether a speech in Hansard is by them.
     *
     * @param  list<int>  $memberIds
     *                                Every member_id the files have, named or not.
     * @return array{prunable: Collection<int, Member>, spoken: Collection<int, Member>}
     *                                                                                   The rows prune() may delete, and those it keeps because a speech points at them.
     */
    public function unlisted(array $memberIds): array
    {
        $members = $this->unlistedQuery($memberIds)->orderBy('member_id')->get();
        $speakers = array_flip(Hansard::whereIn('speaker_id', $members->pluck('member_id'))->distinct()->pluck('speaker_id')->all());
        [$spoken, $prunable] = $members->partition(fn (Member $member): bool => isset($speakers[$member->member_id]));

        return ['prunable' => $prunable->values(), 'spoken' => $spoken->values()];
    }

    /**
     * Deletes rows, and what memberinfo holds for them.
     *
     * @param  Collection<int, Member>  $members
     *                                            Rows from unlisted()'s prunable list.
     */
    public function prune(Collection $members): void
    {
        $ids = $members->pluck('member_id')->all();
        Memberinfo::whereIn('member_id', $ids)->delete();
        Member::whereIn('member_id', $ids)->delete();
    }

    /**
     * The state's rows that are not in the files, as a query.
     *
     * @param  list<int>  $memberIds
     *                                The member_ids the files gave.
     * @return Builder<Member>
     *                         The query.
     */
    private function unlistedQuery(array $memberIds): Builder
    {
        return Member::query()
            ->whereIn('house', array_map(fn (StateChamber $chamber): int => $chamber->number(), $this->state->chambers()))
            ->whereBetween('member_id', [$this->state->idOffset(), $this->state->idOffset() + 999999])
            ->whereNotIn('member_id', $memberIds);
    }
}
