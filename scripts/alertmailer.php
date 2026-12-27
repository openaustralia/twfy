<?php

/**
 * @file
 * Name: alertmailer.php
 * Description: Mailer for email alerts
 * $Id: alertmailer.php,v 1.20 2008/01/25 16:24:14 twfy-live Exp $
 */
function mlog($message): void
{
    echo $message;
}

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Alerts\AlertEmail;
use OpenAustralia\TWFY\Alerts\AlertResults;
use OpenAustralia\TWFY\Alerts\TextAlertEmail;
use OpenAustralia\TWFY\EmailSuppressions;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Indexbatch;
use OpenAustralia\TWFY\Models\User;

include '../www/includes/easyparliament//init.php';
ini_set('memory_limit', -1);
include_once INCLUDESPATH.'easyparliament/member.php';
include_once INCLUDESPATH.'alertmailer_sanitize.php';

$global_start = getmicrotime();

// Get current value of latest batch.
$max_batch_id = Indexbatch::max('indexbatch_id');
mlog('max_batch_id: '.$max_batch_id."\n");

// Last sent is timestamp of last alerts gone out.
// Last batch is the search index batch number last alert went out to.
$lastsent = file('alerts-lastsent');
$lastupdated = trim($lastsent[0]);
if (! $lastupdated) {
    $lastupdated = strtotime('00:00 today');
}
$lastbatch = trim($lastsent[1]);
if (! $lastbatch) {
    $lastbatch = 0;
}
mlog("lastupdated: $lastupdated lastbatch: $lastbatch\n");

// Construct query fragment to select search index batches which
// have been made since last time we ran.
$batch_query_fragment = '';
for ($i = $lastbatch + 1; $i <= $max_batch_id; $i++) {
    $batch_query_fragment .= "batch:$i ";
}
$batch_query_fragment = trim($batch_query_fragment);
mlog('batch_query_fragment: '.$batch_query_fragment."\n");

// For testing purposes, specify nomail on command line to not send out emails.
$nomail = false;
$onlyemail = '';
$fromemail = '';
$toemail = '';
// Write each email to a file in this directory instead of sending it, for Percy.
$savedir = '';
// The date to judge a debate's age against, as YYYY-MM-DD. Null means today.
$today = null;
// Use the new design for everyone, whatever the feature flag says, for Percy.
$newdesign = false;
for ($k = 1; $k < $argc; $k++) {
    if ($argv[$k] == '--nomail') {
        $nomail = true;
    }
    if (preg_match('#^--only=(.*)$#', $argv[$k], $m)) {
        $onlyemail = $m[1];
    }
    if (preg_match('#^--from=(.*)$#', $argv[$k], $m)) {
        $fromemail = $m[1];
    }
    if (preg_match('#^--to=(.*)$#', $argv[$k], $m)) {
        $toemail = $m[1];
    }
    if (preg_match('#^--save-to=(.+)$#', $argv[$k], $m)) {
        $savedir = $m[1];
    }
    if (preg_match('#^--today=(\d{4}-\d\d-\d\d)$#', $argv[$k], $m)) {
        $today = $m[1];
    }
    if ($argv[$k] == '--new-design') {
        $newdesign = true;
    }
}

if ($nomail) {
    mlog("NOT SENDING EMAIL\n");
}
if ($savedir) {
    mlog("SAVING EMAILS TO $savedir, NOT SENDING THEM\n");
    set_mail_transport(function (string $to, string $subject, string $message) use ($savedir): bool {
        return file_put_contents($savedir.'/'.str_replace('/', '_', $to).'.txt', "Subject: $subject\n$message") !== false;
    });
}
if (($fromemail && $onlyemail) || ($toemail && $onlyemail)) {
    mlog("Can't have both from/to and only!\n");
    exit;
}

$active = 0;
$queries = 0;
$unregistered = 0;
$registered = 0;
$sentemails = 0;
$suppressed = 0;
$skip_current = false;

$LIVEALERTS = new ALERT;

$current_email = '';
$current_unsubscribe_url = null;
$found_alerts = [];
$globalsuccess = 1;

// Fetch all confirmed, non-deleted alerts.
$confirmed = 1;
$deleted = 0;
$alertdata = $LIVEALERTS->fetch($confirmed, $deleted);
$alertdata = $alertdata['data'];

// Nothing debate specific, but has to be one of them.
$DEBATELIST = new DEBATELIST;

$results = [];

$outof = count($alertdata);
$start_time = time();
foreach ($alertdata as $alertitem) {
    $active++;
    $email = $alertitem['email'];
    if ($onlyemail && $email != $onlyemail) {
        continue;
    }
    if ($fromemail && strtolower($email) <= $fromemail) {
        continue;
    }
    if ($toemail && strtolower($email) >= $toemail) {
        continue;
    }
    $criteria_raw = sanitizeAlertCriteria($alertitem['criteria']);
    $criteria_batch = $criteria_raw.' '.$batch_query_fragment;

    if ($email != $current_email) {
        if ($found_alerts) {
            write_and_send_email($current_email, $user_id, $found_alerts, $current_unsubscribe_url);
        }
        $current_email = $email;
        // The one-click unsubscribe link in the headers removes every alert
        // at this address, authorised by any one of their tokens.
        $current_unsubscribe_url = ALERT::unsubscribe_url($alertitem['alert_id'], $alertitem['registrationtoken']);
        $found_alerts = [];
        // Skip an address that has hard-bounced before doing any search work.
        // Its alerts stay confirmed, so lifting the suppression resumes them.
        $skip_current = EmailSuppressions::isSuppressed($email);
        if ($skip_current) {
            $suppressed++;
            mlog("\nEMAIL: suppressed address, skipping its alerts\n");

            continue;
        }
        $user_id = User::where('email', $email)->value('user_id');
        if ($user_id !== null) {
            $registered++;
        } else {
            $user_id = 0;
            $unregistered++;
        }
        mlog("\nEMAIL: $email, uid $user_id; memory usage : ".memory_get_usage()."\n");
    }
    if ($skip_current) {
        continue;
    }

    $data = null;
    if (! isset($results[$criteria_batch])) {
        mlog("  ALERT $active/$outof QUERY $queries : Xapian query '$criteria_batch'");
        $start = getmicrotime();
        $SEARCHENGINE = new SEARCHENGINE($criteria_batch);
        // mlog("query_remade: " . $SEARCHENGINE->query_remade() . "\n");.
        $args = [
            // Note: use raw here for URLs, whereas search engine has batch.
            's' => $criteria_raw,
            // Return everything added since last time this script was run.
            'threshold' => $lastupdated,
            'o' => 'c',
            // This is limited to 1000 in hansardlist.php anyway.
            'num' => 1000,
            'pop' => 1,
            // Don't escape ampersands.
            'e' => 1,
        ];
        $data = $DEBATELIST->_get_data_by_search($args);
        // Add to cache (but only for speaker queries, which are commonly repeated)
        if (preg_match('#^speaker:\d+$#', $criteria_raw, $m)) {
            mlog(', caching');
            $results[$criteria_batch] = $data;
        }
        // unset($SEARCHENGINE);
        $total_results = $data['info']['total_results'];
        $queries++;
        mlog(', hits '.$total_results.', time '.(getmicrotime() - $start)."\n");
    } else {
        mlog("  ACTION $active/$outof CACHE HIT : Using cached result for '$criteria_batch'\n");
        $data = $results[$criteria_batch];
    }

    $found = AlertResults::fromSearch($alertitem['alert_id'], $alertitem['registrationtoken'], $criteria_raw, $data, $today);
    if ($found) {
        $found_alerts[] = $found;
    }
}
if ($found_alerts) {
    write_and_send_email($current_email, $user_id, $found_alerts, $current_unsubscribe_url);
}

mlog("\n");

$sss = "Active alerts: $active\nEmail lookups: $registered registered, $unregistered unregistered\nQuery lookups: $queries\nSent emails: $sentemails\nSuppressed addresses skipped: $suppressed\n";
if ($globalsuccess) {
    $sss .= 'Everything went swimmingly, in ';
} else {
    $sss .= 'Something went wrong! Total time: ';
}
$sss .= (getmicrotime() - $global_start)."\n\n";
mlog($sss);
if (! $nomail && ! $onlyemail && ! $savedir) {
    $fp = fopen('alerts-lastsent', 'w');
    fwrite($fp, time()."\n");
    fwrite($fp, $max_batch_id);
    fclose($fp);
    mail(ALERT_STATS_EMAILS, 'Email alert statistics', $sss, 'From: Email Alerts <'.ALERT_STATS_SENDER.'>');
}
mlog(date('r')."\n");

/**
 * @param  list<AlertResults>  $found_alerts
 */
function write_and_send_email(string $email, int $user_id, array $found_alerts, ?string $unsubscribe_url = null): void
{
    global $globalsuccess, $sentemails, $nomail, $start_time, $savedir;

    $new = new_design_email($user_id, $found_alerts, $unsubscribe_url);
    $data = $new['text'] ?? TextAlertEmail::write($found_alerts, (bool) $user_id);
    $sentemails++;
    mlog("SEND $sentemails : Sending email to $email ... ");
    $d = ['to' => $email, 'template' => 'alert_mailout', 'unsubscribe_url' => $unsubscribe_url];
    $m = ['DATA' => $data];
    if (! $nomail) {
        if ($new && $savedir) {
            $success = file_put_contents("$savedir/$email.html", $new['html']) && file_put_contents("$savedir/$email.txt", "Subject: {$new['subject']}\n$data");
        } elseif ($new) {
            $success = send_email($email, $new['subject'], $data, true, 'alert', $unsubscribe_url, $new['html']);
        } else {
            // True = "Precedence: bulk".
            $success = send_template_email($d, $m, true);
        }
        mlog('sent ... ');
        // Sleep if time between sending mails is less than a certain number of seconds on average.
        // Number of seconds per mail not to be quicker than.
        if (((time() - $start_time) / $sentemails) < 0.5) {
            mlog('pausing ... ');
            sleep(1);
        }
    } else {
        mlog($data);
        $success = 1;
    }
    mlog("done\n");
    if (! $success) {
        $globalsuccess = 0;
    }
}

/**
 * The redesigned email, or null when the person still gets the old one.
 *
 * @param  list<AlertResults>  $found_alerts
 * @return array{subject: string, text: string, html: string}|null
 */
function new_design_email(int $user_id, array $found_alerts, ?string $unsubscribe_url): ?array
{
    global $newdesign, $today;

    $user = $user_id ? User::find($user_id) : null;
    if (! $newdesign && ! UserFeatures::enabledFor($user, UserFeatures::ALERT_EMAILS)) {
        return null;
    }
    try {
        $email = new AlertEmail($found_alerts, $user !== null, $unsubscribe_url, Carbon::parse($today ?? 'now'));

        return ['subject' => $email->subject(), 'text' => $email->text(), 'html' => $email->html()];
    } catch (Throwable $e) {
        // Stopping here would leave alerts-lastsent alone, and the next run would email everyone again.
        \Sentry\captureException($e);
        mlog('NEW DESIGN FAILED, using the old one: '.$e->getMessage()."\n");

        return null;
    }
}
