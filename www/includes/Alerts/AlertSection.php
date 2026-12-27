<?php

namespace OpenAustralia\TWFY\Alerts;

use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * One alert as the redesigned email shows it: who or what it follows, and what it found.
 */
final class AlertSection
{
    /**
     * The person it follows, as they were for the latest speech it found, or null when it follows words alone.
     *
     * @var array<string, mixed>|null
     */
    private readonly ?array $speaker;

    /**
     * The words it looks for, such as “climate” and “cost of living”. Empty for a person alone.
     */
    public readonly string $words;

    public function __construct(private readonly AlertResults $results)
    {
        $alert = new Alert(['criteria' => $results->criteria]);
        // A search for several people at once has no one person to show, so it is described in words.
        $onePerson = preg_match_all('/(?:^| )speaker:\d+/', $results->criteria) === 1;
        $this->speaker = $onePerson ? self::latestSpeaker($results) : null;
        $this->words = $this->speaker && $alert->keywords() === '' ? '' : self::quoted($alert->keywords(), $results->description);
    }

    public function id(): string
    {
        return 'alert-'.$this->results->alertId;
    }

    public function isPerson(): bool
    {
        return $this->speaker !== null;
    }

    /**
     * The person's name, or the words.
     */
    public function title(): string
    {
        return $this->speaker ? self::name($this->speaker) : $this->words;
    }

    /**
     * What it follows in one phrase, such as "Alex Example mentioning “climate”".
     */
    public function label(): string
    {
        return $this->title().($this->isPerson() && $this->words !== '' ? " mentioning $this->words" : '');
    }

    /**
     * The house the person sits in.
     */
    public function house(): ?House
    {
        return $this->speaker ? House::tryFrom((int) $this->speaker['house']) : null;
    }

    /**
     * Such as "Member for Exampleton".
     */
    public function role(): string
    {
        return $this->speaker ? self::roleOf($this->speaker) : '';
    }

    /**
     * The address of the person's photo, or null when there is none.
     */
    public function photo(): ?string
    {
        [$photo] = $this->speaker ? find_rep_image($this->speaker['person_id']) : [null];

        return $photo ? AlertEmail::url($photo) : null;
    }

    /**
     * How much it found, such as "Spoke twice since your last alert".
     */
    public function summary(): string
    {
        $chambers = $this->results->chambers;
        $times = self::times(array_sum(array_map(fn (ChamberResults $chamber): int => $chamber->total, $chambers)));
        if ($this->isPerson()) {
            return "Spoke $times since your last alert";
        }
        $places = array_map(fn (ChamberResults $chamber): string => $chamber->house === House::Senate ? 'in the Senate' : 'in the House', $chambers);
        if (count($chambers) === 1) {
            return "Mentioned $times {$places[0]} since your last alert";
        }

        return "Mentioned $times since your last alert: ".implode(', ', array_map(
            fn (ChamberResults $chamber, string $place): string => ($chamber->total < 3 ? self::times($chamber->total) : $chamber->total)." $place",
            $chambers,
            $places,
        ));
    }

    /**
     * The speeches to show. Each names its house when the alert can find speeches in both.
     *
     * @return list<array{house: House, showHouse: bool, date: Carbon, debate: string, title: string, url: string, speaker: string, role: string, html: HtmlString, text: string}>
     */
    public function speeches(): array
    {
        $rows = array_merge(...array_map(
            fn (ChamberResults $chamber): array => array_map(fn (array $row): array => [$chamber->house, $row], $chamber->shown),
            $this->results->chambers,
        ));
        $ids = array_merge(array_column(array_column($rows, 1), 'section_id'), array_column(array_column($rows, 1), 'subsection_id'));
        $headings = Epobject::whereIn('epobject_id', $ids)->pluck('body', 'epobject_id')->map(fn (?string $heading): string => StoredText::plain((string) $heading));
        $showHouse = ! $this->isPerson() || count($this->results->chambers) > 1;

        return array_map(function (array $item) use ($headings, $showHouse): array {
            [$house, $row] = $item;
            $debate = $headings[$row['section_id']] ?? '';
            $topic = $row['subsection_id'] == $row['section_id'] ? '' : $headings[$row['subsection_id']] ?? '';
            // A heading found by itself is its own title.
            $title = $topic ?: $debate ?: StoredText::plain((string) $row['parent']['body']);

            return [
                'house' => $house,
                'showHouse' => $showHouse,
                'date' => Carbon::parse($row['hdate']),
                'debate' => $topic === '' ? '' : $debate,
                'title' => $title,
                'url' => AlertEmail::url($row['listurl']),
                'speaker' => empty($row['speaker']) ? '' : self::name($row['speaker']),
                'role' => empty($row['speaker']) || $this->isPerson() ? '' : self::roleOf($row['speaker']),
                'html' => self::highlighted($row['body'], '<strong style="background-color:#ccfbf1;color:#0f172a">', '</strong>', e(...)),
                'text' => (string) self::highlighted($row['body'], '*', '*', fn (string $text): string => $text),
            ];
        }, $rows);
    }

    /**
     * Links to the rest, one for each house with more than the email shows.
     *
     * @return list<array{house: House, label: string, url: string}>
     */
    public function more(): array
    {
        $chambers = $this->results->chambers;

        return array_values(array_map(fn (ChamberResults $chamber): array => [
            'house' => $chamber->house,
            'label' => 'See all '.number_format($chamber->total).($this->isPerson() && count($chambers) === 1 ? ' speeches' : ' in the '.$chamber->house->title()),
            'url' => AlertEmail::url('/search/?'.http_build_query(['s' => $this->results->criteria.' section:'.ChamberResults::section($chamber->house), 'o' => 'd'])),
        ], array_filter($chambers, fn (ChamberResults $chamber): bool => $chamber->hasMore())));
    }

    /**
     * Everything this alert can find, newest first.
     */
    public function searchUrl(): string
    {
        return AlertEmail::url('/search/?'.http_build_query(['s' => $this->results->criteria, 'o' => 'd']));
    }

    public function stopUrl(): string
    {
        return AlertEmail::url("/D/{$this->results->alertId}-{$this->results->token}");
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function latestSpeaker(AlertResults $results): ?array
    {
        $rows = array_filter(array_merge(...array_map(fn (ChamberResults $chamber): array => $chamber->shown, $results->chambers)), fn (array $row): bool => ! empty($row['speaker']));
        usort($rows, fn (array $a, array $b): int => $b['hdate'] <=> $a['hdate']);

        return $rows[0]['speaker'] ?? null;
    }

    /**
     * Words as people would say them. A search too complex for that is described instead.
     */
    private static function quoted(string $keywords, string $description): string
    {
        if (! preg_match('/^(?:"[^"]+"|[\w\'’]+)(?: +(?:"[^"]+"|[\w\'’]+))*$/u', $keywords) || preg_match('/\b(?:AND|OR|NOT|NEAR)\b/', $keywords)) {
            return trim((string) preg_replace('/^containing /', '', $description));
        }
        preg_match_all('/"([^"]+)"|([^\s"]+)/u', $keywords, $found, PREG_SET_ORDER);

        return collect($found)->map(fn (array $word): string => '“'.($word[2] ?? $word[1]).'”')->join(', ', ' and ');
    }

    /**
     * @param  array<string, mixed>  $speaker
     */
    private static function name(array $speaker): string
    {
        return StoredText::decode(member_full_name($speaker['house'], $speaker['title'], $speaker['first_name'], $speaker['last_name'], $speaker['constituency']));
    }

    /**
     * @param  array<string, mixed>  $speaker
     */
    private static function roleOf(array $speaker): string
    {
        $place = StoredText::decode($speaker['constituency']);
        $house = House::tryFrom((int) $speaker['house']);
        if ($house === null || $place === '') {
            return '';
        }
        if ($house === House::Representatives) {
            return "Member for $place";
        }
        $place = State::tryFrom(strtolower($place))?->title() ?? $place;

        return 'Senator for '.(str_ends_with($place, 'Territory') ? 'the ' : '').$place;
    }

    private static function times(int $count): string
    {
        return match ($count) {
            1 => 'once',
            2 => 'twice',
            default => number_format($count).' times',
        };
    }

    /**
     * An extract with the words that were searched for marked.
     *
     * @param  callable(string): string  $escape
     */
    private static function highlighted(string $body, string $open, string $close, callable $escape): HtmlString
    {
        $parts = preg_split('#(<span class="hi">|</span>)#', $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        return new HtmlString(implode('', array_map(fn (string $part): string => match ($part) {
            '<span class="hi">' => $open,
            '</span>' => $close,
            default => $escape(StoredText::decode($part)),
        }, $parts)));
    }
}
