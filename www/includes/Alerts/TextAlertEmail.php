<?php

namespace OpenAustralia\TWFY\Alerts;

use OpenAustralia\TWFY\Enums\House;

/**
 * Writes the plain text alert email, to go in the alert_mailout template.
 */
final class TextAlertEmail
{
    private const SITE = 'http://www.openaustralia.org';

    /**
     * @param  list<AlertResults>  $alerts  The alerts that found something, for one address.
     * @param  bool  $registered  Whether the address has an account.
     */
    public static function write(array $alerts, bool $registered): string
    {
        return implode('', array_map(self::alert(...), $alerts))
            ."====================\n\n"
            .($registered
                ? 'As a registered user, visit '.self::SITE."/user/\nto unsubscribe from, or manage, your alerts.\n"
                : "If you register on the site, you will be able to manage your\nalerts there as well as post comments. :)\n");
    }

    private static function alert(AlertResults $alert): string
    {
        $text = '';
        foreach ($alert->chambers as $chamber) {
            $text .= self::chamber($alert, $chamber);
        }

        return $text."To unsubscribe from your alert for items {$alert->description}, please use:\n".self::SITE."/D/{$alert->alertId}-{$alert->token}\n\n";
    }

    private static function chamber(AlertResults $alert, ChamberResults $chamber): string
    {
        $debates = match ($chamber->house) {
            House::Representatives => 'House of Representatives debate',
            House::Senate => 'Senate debate',
        }.($chamber->total === 1 ? '' : 's');
        $heading = ucfirst(str_replace('containing ', '', $alert->description))." : {$chamber->total} $debates";

        $text = "$heading\n".str_repeat('=', strlen($heading))."\n\n";
        if ($chamber->hasMore()) {
            $text .= "There are more results than we have shown here. See more:\n".self::SITE.'/search/?s='.urlencode($alert->criteria).'+section:'.ChamberResults::section($chamber->house)."&o=d\n\n";
        }

        return $text.implode('', array_map(self::item(...), $chamber->shown));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function item(array $row): string
    {
        $debate = str_replace(['&#8212;', '<span class="hi">', '</span>'], ['-', '*', '*'], $row['parent']['body']);
        // The email is sent as ISO-8859-1, where "\xa3" is a pound sign.
        $speech = str_replace(['&#163;', '&#8212;', '<span class="hi">', '</span>'], ["\xa3", '-', '*', '*'], $row['body']);
        if (! empty($row['speaker'])) {
            $speaker = $row['speaker'];
            $speech = html_entity_decode(member_full_name($speaker['house'], $speaker['title'], $speaker['first_name'], $speaker['last_name'], $speaker['constituency'])).': '.$speech;
        }

        return "$debate (".format_date($row['hdate'], SHORTDATEFORMAT).")\n".self::SITE.$row['listurl']."\n".wordwrap($speech, 72)."\n\n";
    }
}
