<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;

/**
 * The days a parliament was expected to sit, from its list of recesses: any weekday between the first recess and the
 * last that falls in none of them.
 */
final readonly class ExpectedSittings {

    /**
     * The stretches between recesses, each as its first and last day, as YYYY-MM-DD, in order.
     *
     * @var list<array{0: string, 1: string}>
     */
    private array $between;

    /**
     * Holds the recesses.
     *
     * @param list<array{0: string, 1: string}> $recesses
     *   Each recess's first and last day, as YYYY-MM-DD, in order.
     */
    public function __construct(array $recesses) {
        $between = [];
        for ($i = 1; $i < count($recesses); $i++) {
            $from = Carbon::parse($recesses[$i - 1][1])->addDay()->toDateString();
            $to = Carbon::parse($recesses[$i][0])->subDay()->toDateString();
            if ($from <= $to) {
                $between[] = [$from, $to];
            }
        }
        $this->between = $between;
    }

    /**
     * The federal Parliament's, from the recess list in recess.php.
     */
    public static function federal(): self {
        include_once __DIR__ . '/../easyparliament/recess.php';

        return new self($GLOBALS['recessdates'][1] ?? []);
    }

    /**
     * Whether the parliament was expected to sit on a day. Days outside the list are never expected.
     */
    public function on(Carbon $date): bool {
        $day = $date->toDateString();
        foreach ($this->between as [$from, $to]) {
            if ($day >= $from && $day <= $to) {
                return !$date->isWeekend();
            }
        }
        return false;
    }

    /**
     * The first day after a date the parliament was expected to sit, or null.
     */
    public function after(Carbon $date): ?Carbon {
        foreach ($this->between as [$from, $to]) {
            $day = Carbon::parse(max($from, $date->copy()->addDay()->toDateString()));
            for (; $day->toDateString() <= $to; $day->addDay()) {
                if (!$day->isWeekend()) {
                    return $day;
                }
            }
        }
        return null;
    }

    /**
     * The last day before a date the parliament was expected to sit, or null.
     */
    public function before(Carbon $date): ?Carbon {
        foreach (array_reverse($this->between) as [$from, $to]) {
            $day = Carbon::parse(min($to, $date->copy()->subDay()->toDateString()));
            for (; $day->toDateString() >= $from; $day->subDay()) {
                if (!$day->isWeekend()) {
                    return $day;
                }
            }
        }
        return null;
    }

}
