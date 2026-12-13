<?php

namespace OpenAustralia\TWFY\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Debates\DebatesHouse;

/**
 * What a week of debates can be asked: one house, and a day of the week to show. Anything else answers 404.
 */
class SittingWeekRequest extends FormRequest {

    /**
     * @return array<string, list<string>>
     *   Rules for each query parameter. house() and week() check them, as a bad address is a missing page here.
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
     * The day asked for, or null for the latest week with a sitting.
     */
    public function week(): ?Carbon {
        if (!$this->filled('week')) {
            return null;
        }
        $week = (string) $this->query('week');
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $week) === 1, 404);
        $date = Carbon::createFromFormat('!Y-m-d', $week);
        abort_if(!$date || $date->format('Y-m-d') !== $week, 404);

        return $date;
    }

}
