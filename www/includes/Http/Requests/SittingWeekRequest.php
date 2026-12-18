<?php

namespace OpenAustralia\TWFY\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;

/**
 * What a week or year of debates can be asked: one house, a day of the week or a year to show. Anything else answers
 * 404.
 */
class SittingWeekRequest extends FormRequest {

    /**
     * @return array<string, list<string>>
     *   Rules for each query parameter. house(), state(), week(), day() and year() check them, as a bad address is a missing
     *   page here.
     */
    public function rules(): array {
        return [];
    }

    /**
     * The one house asked for, or null for all of them.
     *
     * @param list<\OpenAustralia\TWFY\Debates\DebatesHouse> $houses
     *   The parliament's houses.
     */
    public function house(array $houses): ?DebatesHouse {
        if (!$this->filled('house')) {
            return null;
        }
        return collect($houses)->firstWhere('key', $this->query('house')) ?? abort(404);
    }

    /**
     * The state or territory asked for, or null for the federal Parliament.
     *
     * Only one whose debates are loaded, and only for people who can see state parliaments.
     */
    public function state(): ?State {
        if (!$this->filled('state')) {
            return null;
        }
        $state = State::tryFrom((string) $this->query('state'));
        abort_unless($state?->isLoaded() && UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS), 404);

        return $state;
    }

    /**
     * The day asked for as ?week=, or null for the latest week with a sitting.
     */
    public function week(): ?Carbon {
        return $this->dateIn('week');
    }

    /**
     * The day asked for as ?d=, as old links do, or null.
     */
    public function day(): ?Carbon {
        return $this->dateIn('d');
    }

    /**
     * The year asked for, or null for the latest year with a sitting.
     */
    public function year(): ?int {
        if (!$this->filled('year')) {
            return null;
        }
        $year = (string) $this->query('year');
        abort_unless(preg_match('/^\d{4}$/', $year) === 1, 404);

        return (int) $year;
    }

    /**
     * A day given as YYYY-MM-DD in a query parameter, or null when there is none.
     */
    private function dateIn(string $key): ?Carbon {
        if (!$this->filled($key)) {
            return null;
        }
        $value = (string) $this->query($key);
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1, 404);
        $date = Carbon::createFromFormat('!Y-m-d', $value);
        abort_if(!$date || $date->format('Y-m-d') !== $value, 404);

        return $date;
    }

}
