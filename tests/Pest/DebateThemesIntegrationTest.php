<?php

/**
 * @file
 * Key phrases of sitting days and themes of months, for the House of Representatives. The debates are made up.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use OpenAustralia\TWFY\Models\DebateTheme;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\SittingDayPhrase;
use OpenAustralia\TWFY\Themes\MonthlyThemes;
use OpenAustralia\TWFY\Themes\SittingDayPhrases;
use OpenAustralia\TWFY\Themes\ThemeGroups;

uses(TransactionalTestCase::class);

/**
 * Saves a day of the House of Representatives: a heading and a speech under it.
 */
function themes_spec_day(string $date, string $heading, string $speech): void {
    static $position = 0;
    foreach ([[10, $heading], [12, $speech]] as [$htype, $body]) {
        $position++;
        $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);
        Hansard::create([
            'epobject_id' => $text->epobject_id,
            'gid' => "uk.org.publicwhip/debate/$date.$position.1",
            'htype' => $htype,
            'speaker_id' => 0,
            'major' => 1,
            'minor' => 0,
            'section_id' => 0,
            'subsection_id' => 0,
            'hpos' => $position,
            'hdate' => $date,
            'source_url' => '',
        ]);
    }
}

/**
 * A phrase as MonthlyThemes finds it.
 */
function themes_spec_phrase(string $label, float $score, array $days): array {
    return ['phrase' => mb_strtolower($label), 'label' => $label, 'score' => $score, 'days' => $days];
}

beforeEach(function () {
    $everyDay = 'The Prime Minister answered. The Prime Minister spoke again.';
    themes_spec_day('2036-02-04', 'Defence', "<p>$everyDay The Defence Force and the Defence Force budget.</p>");
    themes_spec_day('2036-02-05', 'Defence', "<p>$everyDay The Defence Force was praised.</p>");
    themes_spec_day('2036-03-03', 'Cost of Living', "<p>$everyDay The cost of living bites. The cost of living is rising. Families feel the cost of living. The Fair Work Act and the Fair Work Act review.</p>");
    themes_spec_day('2036-03-04', 'Cost of Living', "<p>$everyDay The cost of living again, and the cost of living crisis. Prices and the cost of living.</p>");
    $this->days = new SittingDayPhrases();
    $this->days->calculate(1, Carbon::parse('2036-02-04'));
    $this->days->calculate(1, Carbon::parse('2036-02-05'));
    $this->labels = fn (array $phrases): array => array_column($phrases, 'label');
});

describe('SittingDayPhrases::sittingDays()', function () {
    it('lists the days the house sat', function () {
        $days = $this->days->sittingDays(1, Carbon::parse('2036-03-01'), Carbon::parse('2036-03-31'));
        expect(array_map(fn (Carbon $day): string => $day->toDateString(), $days))->toBe(['2036-03-03', '2036-03-04']);
    });
});

describe('SittingDayPhrases::calculate()', function () {
    it('saves the day\'s phrases', function () {
        $this->days->calculate(1, Carbon::parse('2036-03-03'));
        expect(SittingDayPhrase::where('major', 1)->whereDate('hdate', '2036-03-03')->pluck('phrase')->all())->toContain('cost of living');
    });

    it('replaces phrases saved before', function () {
        $count = $this->days->calculate(1, Carbon::parse('2036-03-03'));
        $this->days->calculate(1, Carbon::parse('2036-03-03'));
        expect(SittingDayPhrase::where('major', 1)->whereDate('hdate', '2036-03-03')->count())->toBe($count);
    });

    it('saves nothing for a day without debates', function () {
        expect($this->days->calculate(1, Carbon::parse('2036-03-05')))->toBe(0);
    });
});

describe('SittingDayPhrases::top()', function () {
    beforeEach(function () {
        $this->days->calculate(1, Carbon::parse('2036-03-03'));
        $this->top = ($this->labels)($this->days->top(1, Carbon::parse('2036-03-03'), 8));
    });

    it('says what the day was about', function () {
        expect($this->top[0])->toBe('cost of living');
    });

    it('leaves out a phrase of every day', function () {
        expect($this->top)->not->toContain('Prime Minister');
    });

    it('keeps a phrase new to the day', function () {
        expect($this->top)->toContain('Fair Work Act');
    });
});

describe('MonthlyThemes::calculate()', function () {
    beforeEach(function () {
        $this->days->calculate(1, Carbon::parse('2036-03-03'));
        $this->days->calculate(1, Carbon::parse('2036-03-04'));
        $this->themes = (new MonthlyThemes())->calculate(1, Carbon::parse('2036-03-15'));
        $this->themeLabels = array_map(fn (DebateTheme $theme): string => $theme->label, $this->themes);
    });

    it('finds the month\'s theme', function () {
        expect($this->themeLabels[0])->toBe('cost of living');
    });

    it('leaves out a phrase of every month', function () {
        expect($this->themeLabels)->not->toContain('Prime Minister');
    });

    it('leaves out a phrase of one day', function () {
        expect($this->themeLabels)->not->toContain('Fair Work Act');
    });

    it('numbers the themes from 1', function () {
        expect($this->themes[0]->rank)->toBe(1);
    });

    it('saves them under the month', function () {
        expect(DebateTheme::where('major', 1)->whereDate('month', '2036-03-01')->count())->toBe(count($this->themes));
    });

    it('replaces themes saved before', function () {
        (new MonthlyThemes())->calculate(1, Carbon::parse('2036-03-01'));
        expect(DebateTheme::where('major', 1)->whereDate('month', '2036-03-01')->count())->toBe(count($this->themes));
    });

    it('finds none in a month without sittings', function () {
        expect((new MonthlyThemes())->calculate(1, Carbon::parse('2036-04-01')))->toBe([]);
    });
});

describe('debates:day-phrases', function () {
    it('saves each sitting day in the range', function () {
        Artisan::call('debates:day-phrases', ['--from' => '2036-03-01', '--to' => '2036-03-31', '--house' => ['representatives']]);
        expect(SittingDayPhrase::where('major', 1)->whereDate('hdate', '>=', '2036-03-01')->distinct()->count('hdate'))->toBe(2);
    });

    it('fails for an unknown house', function () {
        expect(Artisan::call('debates:day-phrases', ['--house' => ['lords']]))->toBe(1);
    });
});

describe('ThemeGroups::group()', function () {
    beforeEach(function () {
        $this->themes = [
            themes_spec_phrase('gas supply', 5.0, ['2036-05-05', '2036-05-06']),
            themes_spec_phrase('defence security', 4.0, ['2036-05-05', '2036-05-07']),
            themes_spec_phrase('gas market', 3.0, ['2036-05-06', '2036-05-08']),
            themes_spec_phrase('market reform', 1.0, ['2036-05-09', '2036-05-10']),
        ];
        $this->groups = (new ThemeGroups())->group(1, Carbon::parse('2036-05-01'), $this->themes);
    });

    it('joins phrases that share a word', function () {
        expect(array_column($this->groups, 'label'))->toBe(['gas supply', 'defence security', 'market reform']);
    });

    it('adds up the scores', function () {
        expect($this->groups[0]['score'])->toBe(8.0);
    });

    it('counts each sitting day once', function () {
        expect($this->groups[0]['days'])->toBe(['2036-05-05', '2036-05-06', '2036-05-08']);
    });

    it('lists the phrases it joined', function () {
        expect($this->groups[0]['joined'])->toBe(['gas market']);
    });

    it('does not join through a joined phrase', function () {
        expect($this->groups[2]['joined'])->toBe([]);
    });

    describe('with a word in the key phrases of most days', function () {
        beforeEach(function () {
            $now = Carbon::now();
            $rows = [];
            foreach (range(1, 10) as $day) {
                $rows[] = ['major' => 1, 'hdate' => sprintf('2036-04-%02d', $day), 'phrase' => 'state government', 'label' => 'state government', 'score' => 1, 'occurrences' => 1, 'created_at' => $now, 'updated_at' => $now];
            }
            SittingDayPhrase::query()->insert($rows);
            $this->common = (new ThemeGroups())->group(1, Carbon::parse('2036-05-01'), [
                themes_spec_phrase('federal government', 5.0, ['2036-05-05']),
                themes_spec_phrase('state government', 4.0, ['2036-05-06']),
            ]);
        });

        it('keeps phrases that share only that word apart', function () {
            expect(array_column($this->common, 'label'))->toBe(['federal government', 'state government']);
        });
    });
});

describe('debates:themes-history', function () {
    it('saves the themes of each month in the range', function () {
        Artisan::call('debates:themes-history', ['--from' => '2036-03', '--to' => '2036-03', '--house' => ['representatives']]);
        expect(DebateTheme::where('major', 1)->whereDate('month', '2036-03-01')->value('label'))->toBe('cost of living');
    });

    it('works out the days not done yet', function () {
        Artisan::call('debates:themes-history', ['--from' => '2036-03', '--to' => '2036-03', '--house' => ['representatives']]);
        expect(SittingDayPhrase::where('major', 1)->whereDate('hdate', '2036-03-03')->exists())->toBeTrue();
    });

    it('starts a year after the first sitting day', function () {
        Hansard::where('major', 1)->where('hdate', '<', '2036-01-01')->delete();
        Artisan::call('debates:themes-history', ['--to' => '2037-01', '--house' => ['representatives']]);
        expect(DebateTheme::where('major', 1)->count())->toBe(0);
    });

    it('fails for a month it can\'t read', function () {
        expect(Artisan::call('debates:themes-history', ['--from' => 'March']))->toBe(1);
    });

    it('fails for an unknown house', function () {
        expect(Artisan::call('debates:themes-history', ['--house' => ['lords']]))->toBe(1);
    });
});

describe('debates:themes', function () {
    it('saves the month\'s themes', function () {
        Artisan::call('debates:themes', ['--month' => '2036-03', '--house' => ['representatives']]);
        expect(DebateTheme::where('major', 1)->whereDate('month', '2036-03-01')->value('label'))->toBe('cost of living');
    });

    it('fails for a month it can\'t read', function () {
        expect(Artisan::call('debates:themes', ['--month' => 'March']))->toBe(1);
    });

    it('fails for an unknown house', function () {
        expect(Artisan::call('debates:themes', ['--house' => ['lords']]))->toBe(1);
    });

    describe('when a day before has no phrases', function () {
        beforeEach(function () {
            SittingDayPhrase::where('major', 1)->whereDate('hdate', '2036-02-05')->delete();
            DebateTheme::create(['major' => 1, 'month' => '2036-03-01', 'rank' => 1, 'phrase' => 'kept', 'label' => 'kept', 'score' => 1, 'sitting_days' => 2]);
            $this->status = Artisan::call('debates:themes', ['--month' => '2036-03', '--house' => ['representatives']]);
        });

        it('fails', function () {
            expect($this->status)->toBe(1);
        });

        it('keeps the themes saved before', function () {
            expect(DebateTheme::where('major', 1)->whereDate('month', '2036-03-01')->value('label'))->toBe('kept');
        });

        it('says what to run', function () {
            expect(Artisan::output())->toContain('debates:day-phrases --from=2035-03-01 --to=2036-02-29 --house=representatives');
        });
    });

    describe('without sitting days before', function () {
        it('fails', function () {
            expect(Artisan::call('debates:themes', ['--month' => '2036-02', '--house' => ['representatives']]))->toBe(1);
        });
    });
});
