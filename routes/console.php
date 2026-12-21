<?php

/**
 * @file
 * Laravel's console commands.
 */

use Illuminate\Support\Facades\Artisan;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;

// A date alone cannot distinguish two houses sitting on the same day.
// Only a chamber-day whose rows are all explicitly final can be skipped.
Artisan::command('hansard:state-days {state} {--counts} {--date=}', function (): int {
    $state = State::tryFrom($this->argument('state'));
    if (!$state?->isLoaded() || !$this->getApplication()->has('hansard:load-' . $state->value)) {
        $this->error('No Hansard loader for ' . $this->argument('state'));
        return 1;
    }

    $inventory = [];
    foreach ($state->chambers() as $chamber) {
        $days = [];
        $rows = Hansard::where('major', $chamber->major())
          ->when($this->option('date'), fn ($query, $date) => $query->where('hdate', $date))
          ->select(['hdate', 'proof'])
          ->selectRaw('COUNT(*) AS row_count')
          ->groupBy('hdate', 'proof')->cursor();
        $counts = [];
        foreach ($rows as $row) {
            $date = $row->hdate->toDateString();
            $counts[$date] = ($counts[$date] ?? 0) + (int) $row->row_count;
            if ($row->proof === false) {
                $days[$date] ??= 'final';
            } else {
                $days[$date] = 'refresh';
            }
        }
        if ($this->option('counts')) {
            foreach ($days as $date => $status) {
                $days[$date] = ['status' => $status, 'count' => $counts[$date]];
            }
        }
        $inventory[$chamber->slug()] = (object) $days;
    }
    $this->line(json_encode($inventory, JSON_THROW_ON_ERROR));
    return 0;
})->purpose('List loaded sitting days and proof status by chamber for the state update');
