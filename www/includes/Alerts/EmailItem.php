<?php

namespace OpenAustralia\TWFY\Alerts;

use OpenAustralia\TWFY\Support\StoredText;

/**
 * One search result as plain text, for an alert email.
 */
class EmailItem
{
    /**
     * The heading the item is under with its date, its address, and what was said, wrapped to 72 characters.
     *
     * @param  array<string, mixed>  $row
     *                                     A row from HANSARDLIST::_get_data_by_search().
     */
    public static function text(array $row): string
    {
        $speaker = ! empty($row['speaker'])
            ? member_full_name($row['speaker']['house'], $row['speaker']['title'], $row['speaker']['first_name'], $row['speaker']['last_name'], $row['speaker']['constituency']).': '
            : '';

        return self::plain($row['parent']['body']).' ('.format_date($row['hdate'], SHORTDATEFORMAT).")\n"
            .'https://'.DOMAIN.$row['listurl']."\n"
            .wordwrap(self::plain($speaker.$row['body']), 72)."\n\n";
    }

    /**
     * Stored HTML as plain text, with the words searched for between asterisks.
     */
    private static function plain(string $html): string
    {
        return StoredText::plain(preg_replace('~<span class="hi">(.*?)</span>~', '*$1*', $html));
    }
}
