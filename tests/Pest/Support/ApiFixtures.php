<?php

/**
 * @file
 * Fictional rows for the API specs, committed so the built-in server, a separate process, can read them.
 */

use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Models\ApiDailyUsage;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\ApiStat;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Indexbatch;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\Moffice;
use OpenAustralia\TWFY\Models\Personinfo;
use OpenAustralia\TWFY\Models\PostcodeLookup;
use OpenAustralia\TWFY\Search\SearchIndexer;

/**
 * A small fictional parliament: two keys held by one person, members, an electoral division and one sitting day.
 *
 * Every id sits between FIRST_ID and LAST_ID, so remove() can clear them without touching anything else.
 */
final class ApiFixtures
{
    public const KEY = 'apispecAaaaaaaaaaaaaaaaa';

    public const SECOND_KEY = 'apispecBbbbbbbbbbbbbbbbb';

    public const DISABLED_KEY = 'apispecDisabledAaaaaaaaa';

    // api_key.user_id is a mediumint.
    public const USER_ID = 8381000;

    public const REPRESENTATIVE = 9810001;

    public const SENATOR = 9810002;

    public const FORMER_REPRESENTATIVE = 9810003;

    // The parser stores names with HTML entities, and the API decodes them.
    public const REPRESENTATIVE_FIRST_NAME = 'Ren&eacute;e';

    public const DIVISION = 'Testvale';

    public const POSTCODE = '9998';

    // Stored with an HTML entity, as the loader may leave one.
    public const WEBSITE = 'https://testvale.example/?a=1&amp;b=2';

    public const DATE = '2026-03-04';

    public const SECTION = 9810101;

    public const SUBSECTION = 9810102;

    public const SPEECH = 9810103;

    // A speech on another day, which only the search specs add.
    public const LATER_DATE = '2026-04-08';

    public const LATER_SPEECH = 9810104;

    // Curly quotes and an accent, as UTF-8, to show how the API encodes them.
    public const SPEECH_BODY = "<p>The caf\u{e9} \u{2018}Testvale\u{2019} opened.</p>";

    /** The XAPIANDB that PageRenderingIntegrationTestCase gives the server. */
    private const INDEX = '/tmp/searchdb';

    /**
     * The index batches there were before indexSpeeches(), or null when it has not run.
     *
     * @var list<int>|null
     */
    private static ?array $batches = null;

    private const FIRST_ID = 9810000;

    private const LAST_ID = 9819999;

    /**
     * Adds the rows, after clearing any a failed run left behind.
     */
    public static function create(): void
    {
        self::requireTestDatabase();
        self::remove();

        foreach ([self::KEY, self::SECOND_KEY] as $key) {
            ApiKey::forceCreate(['user_id' => self::USER_ID, 'api_key' => $key, 'commercial' => 0, 'created' => '2026-01-01 00:00:00', 'reason' => 'API specs']);
        }
        ApiKey::forceCreate(['user_id' => self::USER_ID, 'api_key' => self::DISABLED_KEY, 'commercial' => 0, 'created' => '2026-01-01 00:00:00', 'disabled' => '2026-02-01 00:00:00', 'reason' => 'API specs']);

        self::member(self::REPRESENTATIVE, ['first_name' => self::REPRESENTATIVE_FIRST_NAME, 'last_name' => 'Exampleton']);
        self::member(self::SENATOR, ['house' => 2, 'first_name' => 'Sam', 'last_name' => 'Senatorspec', 'constituency' => 'Tasmania', 'party' => 'Another Party']);
        self::member(self::FORMER_REPRESENTATIVE, ['first_name' => 'Pat', 'last_name' => 'Formerton', 'entered_house' => '2004-10-09', 'left_house' => '2007-11-24', 'left_reason' => 'general_election']);
        Moffice::forceCreate(['moffice_id' => self::REPRESENTATIVE, 'dept' => '', 'position' => 'Minister for Examples', 'from_date' => '2025-01-01', 'to_date' => '9999-12-31', 'person' => self::REPRESENTATIVE, 'source' => '']);

        foreach ([self::REPRESENTATIVE, self::SENATOR] as $person) {
            Personinfo::forceCreate(['person_id' => $person, 'data_key' => 'mp_website', 'data_value' => self::WEBSITE]);
            Personinfo::forceCreate(['person_id' => $person, 'data_key' => 'mp_twitter_url', 'data_value' => 'https://twitter.example/testvale']);
        }

        PostcodeLookup::forceCreate(['postcode' => self::POSTCODE, 'name' => self::DIVISION]);

        self::day();
    }

    /**
     * Indexes the Representative's two speeches and a heading, so a search can find them. Needs PHP's Xapian extension.
     */
    public static function indexSpeeches(): void
    {
        self::$batches = Indexbatch::pluck('indexbatch_id')->all();
        self::laterSpeech();
        File::deleteDirectory(self::INDEX);
        $items = SearchIndexer::items()->whereIn('hansard.epobject_id', [self::SUBSECTION, self::SPEECH, self::LATER_SPEECH]);
        SearchIndexer::open(self::INDEX)->index($items, function (): void {});
    }

    /**
     * Removes what indexSpeeches() made, if it ran.
     */
    public static function removeIndex(): void
    {
        if (self::$batches === null) {
            return;
        }
        File::deleteDirectory(self::INDEX);
        Indexbatch::whereNotIn('indexbatch_id', self::$batches)->delete();
        self::$batches = null;
    }

    /**
     * Adds a second speech by the Representative, in another month, so a search can find two.
     */
    public static function laterSpeech(): void
    {
        self::requireTestDatabase();
        Hansard::whereKey(self::LATER_SPEECH)->delete();
        Epobject::whereKey(self::LATER_SPEECH)->delete();
        Epobject::forceCreate(['epobject_id' => self::LATER_SPEECH, 'title' => '', 'body' => '<p>The library opened.</p>', 'type' => 1]);
        Hansard::forceCreate([
            'epobject_id' => self::LATER_SPEECH,
            'gid' => 'uk.org.publicwhip/debate/'.self::LATER_DATE.'.1.1',
            'htype' => 12,
            'speaker_id' => self::REPRESENTATIVE,
            'major' => 1,
            'section_id' => self::LATER_SPEECH,
            'subsection_id' => self::LATER_SPEECH,
            'hpos' => 1,
            'hdate' => self::LATER_DATE,
            'htime' => '09:30:00',
            'source_url' => '',
            'proof' => false,
        ]);
    }

    /**
     * Removes the rows, and the calls the specs logged with the fictional keys.
     */
    public static function remove(): void
    {
        self::requireTestDatabase();
        $range = [self::FIRST_ID, self::LAST_ID];
        $keyIds = ApiKey::whereIn('api_key', [self::KEY, self::SECOND_KEY, self::DISABLED_KEY])->pluck('id');
        ApiDailyUsage::whereIn('api_key_id', $keyIds)->delete();
        ApiStat::whereIn('api_key', [self::KEY, self::SECOND_KEY, self::DISABLED_KEY])->delete();
        ApiKey::whereIn('api_key', [self::KEY, self::SECOND_KEY, self::DISABLED_KEY])->delete();
        Member::whereBetween('member_id', $range)->delete();
        Moffice::whereBetween('person', $range)->delete();
        Personinfo::whereBetween('person_id', $range)->delete();
        PostcodeLookup::where('postcode', self::POSTCODE)->delete();
        Hansard::whereBetween('epobject_id', $range)->delete();
        Epobject::whereBetween('epobject_id', $range)->delete();
    }

    /**
     * Refuses to write unless the database's name contains "test", as remove() deletes a whole range of ids.
     */
    private static function requireTestDatabase(): void
    {
        $name = (new Member)->getConnection()->getDatabaseName();
        if (! str_contains($name, 'test')) {
            throw new RuntimeException("The database is '$name'; the API fixtures only write to one whose name contains 'test'");
        }
    }

    /**
     * A term for a fictional person, a sitting Representative for Testvale unless told otherwise.
     *
     * @param  array<string, int|string>  $overrides
     *                                                Columns to change.
     */
    private static function member(int $id, array $overrides): void
    {
        Member::forceCreate($overrides + [
            'member_id' => $id,
            'person_id' => $id,
            'house' => 1,
            'title' => '',
            'constituency' => self::DIVISION,
            'party' => 'Example Party',
            'entered_house' => '2022-05-21',
            'left_house' => Member::NO_END_DATE,
            'entered_reason' => 'general_election',
            'left_reason' => 'still_in_office',
        ]);
    }

    /**
     * One House of Representatives debate: a section, a subsection and a speech by the Representative.
     */
    private static function day(): void
    {
        $rows = [
            [self::SECTION, 10, 'Example Bill 2026', '', 0],
            [self::SUBSECTION, 11, 'Second Reading', 'Second Reading', 0],
            [self::SPEECH, 12, '', self::SPEECH_BODY, self::REPRESENTATIVE],
        ];
        foreach ($rows as $hpos => [$id, $htype, $title, $body, $speaker]) {
            Epobject::forceCreate(['epobject_id' => $id, 'title' => $title, 'body' => $body, 'type' => 1]);
            Hansard::forceCreate([
                'epobject_id' => $id,
                'gid' => 'uk.org.publicwhip/debate/'.self::DATE.'.'.($hpos + 1).'.1',
                'htype' => $htype,
                'speaker_id' => $speaker,
                'major' => 1,
                'section_id' => self::SECTION,
                'subsection_id' => $htype === 10 ? 0 : self::SUBSECTION,
                'hpos' => $hpos + 1,
                'hdate' => self::DATE,
                'htime' => '09:3'.$hpos.':00',
                'source_url' => '',
                'proof' => false,
            ]);
        }
    }
}
