<?php

namespace OpenAustralia\TWFY\Alerts;

use Illuminate\Support\Carbon;

/**
 * The redesigned alert email for one address, as HTML and as plain text. People get it once the alert-emails feature
 * is on for them. TextAlertEmail writes the one everyone else gets.
 */
final class AlertEmail
{
    /**
     * How many alerts are shown in full. Gmail cuts off an email over about 100 KB, so any others are links to a search.
     */
    private const IN_FULL = 10;

    /**
     * @var list<AlertSection>
     */
    private readonly array $sections;

    /**
     * @param  list<AlertResults>  $alerts  The alerts that found something.
     * @param  bool  $registered  Whether the address has an account.
     * @param  string  $unsubscribeUrl  Where to stop every alert at the address.
     */
    public function __construct(
        array $alerts,
        private readonly bool $registered,
        private readonly string $unsubscribeUrl,
        private readonly Carbon $date,
    ) {
        $this->sections = array_map(fn (AlertResults $alert): AlertSection => new AlertSection($alert), $alerts);
    }

    /**
     * A page on the site as a full address.
     */
    public static function url(string $path): string
    {
        return 'https://'.DOMAIN.$path;
    }

    /**
     * Such as "New in Parliament: Alex Example, “climate” and 3 more of your alerts".
     */
    public function subject(): string
    {
        $labels = array_map(fn (AlertSection $section): string => $section->label(), $this->sections);
        $more = count($labels) - 2;

        return 'New in Parliament: '.($more > 0 ? "$labels[0], $labels[1] and $more more of your alerts" : implode(' and ', $labels));
    }

    public function html(): string
    {
        return $this->render('alert.email');
    }

    public function text(): string
    {
        return $this->render('alert.email-text');
    }

    private function render(string $view): string
    {
        return twfy_laravel()->make('view')->make($view, [
            'subject' => $this->subject(),
            'date' => $this->date,
            'sections' => array_slice($this->sections, 0, self::IN_FULL),
            'others' => array_slice($this->sections, self::IN_FULL),
            'count' => count($this->sections),
            'registered' => $this->registered,
            'accountUrl' => self::url($this->registered ? '/account/' : '/user/?pg=join'),
            'unsubscribeUrl' => $this->unsubscribeUrl,
            'logo' => self::url(IMAGEPATH.'openaustraliaorg2026.png'),
        ])->render();
    }
}
