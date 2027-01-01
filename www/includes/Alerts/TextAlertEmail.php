<?php

namespace OpenAustralia\TWFY\Alerts;

use Illuminate\Support\Str;

/**
 * Writes the plain text alert email, to go in the alert_mailout template.
 */
final class TextAlertEmail
{
    /**
     * @param  list<AlertResults>  $alerts  The alerts that found something, for one address.
     * @param  bool  $registered  Whether the address has an account.
     */
    public static function write(array $alerts, bool $registered): string
    {
        return implode('', array_map(self::alert(...), $alerts))
            ."====================\n\n"
            .($registered
                ? 'As a registered user, visit '.AlertEmail::url('/user/')."\nto unsubscribe from, or manage, your alerts.\n"
                : "If you register on the site, you will be able to manage your\nalerts there as well as post comments. :)\n");
    }

    private static function alert(AlertResults $alert): string
    {
        $text = '';
        foreach ($alert->chambers as $chamber) {
            $text .= self::chamber($alert, $chamber);
        }

        return $text."To unsubscribe from your alert for items {$alert->description}, please use:\n".AlertEmail::url("/D/{$alert->alertId}-{$alert->token}")."\n\n";
    }

    private static function chamber(AlertResults $alert, ChamberResults $chamber): string
    {
        $heading = ucfirst(str_replace('containing ', '', $alert->description))." : {$chamber->total} {$chamber->house->title()} ".Str::plural('debate', $chamber->total);

        $text = "$heading\n".str_repeat('=', strlen($heading))."\n\n";
        if ($chamber->hasMore()) {
            $text .= "There are more results than we have shown here. See more:\n".AlertEmail::url('/search/?s='.urlencode($alert->criteria).'+section:'.ChamberResults::section($chamber->house).'&o=d')."\n\n";
        }

        return $text.implode('', array_map(EmailItem::text(...), $chamber->shown));
    }
}
