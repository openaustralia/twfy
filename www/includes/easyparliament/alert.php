<?php

/**
 * @file
 * NO HTML IN THIS FILE!!
 *
 * // Name: alert.php
 * // Author:  Richard Allan richard@sheffieldhallam.org.uk
 * // Version: 0.5 beta
 * // Date: 6th Jan 2005
 * // Description:  This file contains ALERT class.
 *
 * The ALERT class allows us to fetch and alter data about any email alert.
 * Functions here:
 *
 * ALERT
 * fetch($confirmed, $deleted)        Fetch all alert data from DB.
 * listalerts()                    Lists all live alerts
 * add($details, $confirmation_email)    Add a new alert to the DB.
 * send_confirmation_email($details)    Done after add()ing the alert.
 * email_exists($email)            Checks if an alert exists with a certain email address.
 * id_exists()                Checks if an alert_id is valid.
 *
 * Accessor functions for each object variable (eg, alert_id()  ).
 *
 * To create a new alert do:
 * $ALERT = new ALERT;
 * $ALERT->add();
 *
 * You can then access all the alert's variables with appropriately named functions, such as:
 * $ALERT->alert_id();
 * $ALERT->email();
 * etc.
 */

use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Database\QueryException;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;
use OpenAustralia\TWFY\Models\Alert as AlertModel;

function alert_details_to_criteria($details)
{
    $criteria = [];
    if (isset($details['keyword']) && $details['keyword']) {
        $criteria[] = $details['keyword'];
    }
    if ($details['pid']) {
        $criteria[] = 'speaker:'.$details['pid'];
    }
    $criteria = implode(' ', $criteria);

    return $criteria;
}

class ALERT
{
    public $alert_id = '';

    public $email = '';

    /**
     * Sets the terms that are used to prdduce the search results.
     */
    public $criteria = '';

    public $deleted = '';

    /**
     * Flag set when user requests deletion of alert.
     */
    /**
     * Boolean - Has the user confirmed via email?
     */
    public $confirmed = '';

    public $registrationtoken = '';

    public function __construct() {}

    /**
     * FUNCTION: fetch.
     */
    public function fetch($confirmed, $deleted)
    {
        // Pass it an alert id and it will fetch data about alerts from the db
        // and put it all in the appropriate variables.
        // Normal usage is for $confirmed variable to be set to true
        // and $deleted variable to be set to false
        // so that only live confirmed alerts are chosen.

        // Look for this alert_id's details.
        $alerts = AlertModel::where('confirmed', (bool) $confirmed)
            ->where('deleted', (bool) $deleted)
            ->orderBy('email')
            ->get(['alert_id', 'email', 'criteria', 'registrationtoken', 'deleted', 'confirmed']);

        $data = $alerts->toArray();
        $info = 'Alert';
        $data = ['info' => $info, 'data' => $data];

        return $data;
    }

    /**
     * FUNCTION: listalserts.
     */
    public function listalerts()
    {

        // Lists all live alerts.

        $tmpdata = [];
        $confirmed = '1';
        $deleted = '0';

        // Get all the data that's to be returned.
        $tmpdata = $this->fetch($confirmed, $deleted);
    }

    /**
     * FUNCTION: add.
     */
    public function add($details, $confirmation_email = false, $instantly_confirm = true)
    {

        /*
        Adds a new alert's info into the database.
        Then calls another function to send them a confirmation email.
        $details is an associative array of all the alert's details, of the form:
        array (
            "email" => "user@foo.com",
            "criteria"    => "speaker:521",
            etc... using the same keys as the object variable names.
        )
        */
        // The BOOL variables confirmed and deleted will be true or false and will need to be
        // converted to 1/0 for MySQL.

        $alerttime = gmdate('YmdHis');

        $criteria = alert_details_to_criteria($details);

        $existing = AlertModel::where('email', $details['email'])
            ->where('criteria', $criteria)
            ->where('confirmed', true);
        $first = (clone $existing)->orderBy('deleted')->first();
        if ($first !== null && $confirmation_email) {
            // Whoever asked may not own the address, so only an email to it says what it already has, or restarts it.
            $this->alert_id = $first->alert_id;
            $this->criteria = $criteria;
            $this->registrationtoken = $first->registrationtoken;

            return $this->send_confirmation_email($details, $first->deleted ? 'alert_confirmation' : 'alert_existing') ? 1 : -1;
        }
        if ($first !== null) {
            if ($first->deleted) {
                // One at a time, as an update to them all would skip Alert::save(), which counts them.
                $existing->get()->each(fn (AlertModel $alert) => $alert->update(['deleted' => false]));

                return 1;
            } else {
                return -2;
            }
        }

        // We have to generate an alert's unique registration token.
        // This will be sent to them via email, so we can confirm they exist.
        // The token will be 22 characters of a random base63 string.

        // We upgraded from 16 to 22 chars in the 2026 move to php 8.0 (still fits in varchar(34) DB field)
        // Uses cryptographically secure random bytes;
        // both +/ are changed to '_' as we use '-' elsewhere as a separator so it's technically base63.
        $token = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '__'), '=');

        try {
            $alert = AlertModel::create([
                'email' => $details['email'],
                'criteria' => $criteria,
                'deleted' => false,
                // Confirmed straight away only when no confirmation email is wanted.
                'confirmed' => ! $confirmation_email && $instantly_confirm,
                // MJ OA-437 add as recommendation.
                'recommended' => $details['recommended'] == 1,
                // The database's clock, not PHP's (#1040).
                'created' => DB::raw('NOW()'),
                // We won't be doing anything clever with the crypt stuff, just need to match this token.
                'registrationtoken' => $token,
            ]);
        } catch (QueryException $e) {
            // Couldn't add the user's data to the DB.
            return -1;
        }

        $this->alert_id = $alert->alert_id;
        $this->criteria = $criteria;
        $this->registrationtoken = $token;

        DomainChecks::checkSignUp($details['email']);

        if ($confirmation_email) {
            // Right, send the email...
            $success = $this->send_confirmation_email($details);

            if ($success) {
                // Email sent OK.
                return 1;
            } else {
                // Couldn't send the email.
                return -1;
            }
        } elseif ($instantly_confirm) {
            // No confirmation email needed.
            return 1;
        }
    }

    /**
     * FUNCTION:  send_confirmation_email.
     */
    public function send_confirmation_email($details, string $template = 'alert_confirmation')
    {

        // After we've add()ed an alert we'll be sending them
        // a confirmation email with a link to confirm their address.
        // $details is the array we just sent to add(), and which it's
        // passed on to us here.
        // A brief check of the facts...
        if (
            ! is_numeric($this->alert_id) ||
            ! isset($details['email']) ||
            $details['email'] == ''
        ) {
            return false;
        }

        // We prefix the registration token with the alert's id and '-'.
        // Not for any particularly good reason, but we do.

        $urltoken = $this->alert_id.'-'.$this->registrationtoken;

        $confirmurl = 'https://'.DOMAIN.WEBPATH.'A/'.$urltoken;

        // Arrays we need to send a templated email.
        $data = [
            'to' => $details['email'],
            'template' => $template,
        ];

        $merge = [
            'FIRSTNAME' => 'THEY WORK FOR YOU',
            'LASTNAME' => ' ALERT CONFIRMATION',
            'CONFIRMURL' => $confirmurl,
            'CRITERIA' => $this->criteria_pretty(),
        ];

        $success = send_template_email($data, $merge);
        if ($success) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * FUNCTION: email_exists.
     */
    public function email_exists($email)
    {
        // Returns true if there's a user with this email address.

        if ($email != '') {
            return AlertModel::where('email', $email)->exists();
        } else {
            return false;
        }

    }

    /**
     * The https link that one-click unsubscribe uses, authorised by the
     * registration token of one of an address's alerts.
     */
    public static function unsubscribe_url(int|string $alert_id, string $registrationtoken): string
    {
        return 'https://'.DOMAIN.WEBPATH.'alert/unsubscribe/?t='.$alert_id.'-'.$registrationtoken;
    }

    /**
     * Functions for accessing the user's variables.
     */
    public function alert_id()
    {
        return $this->alert_id;
    }

    public function email()
    {
        return $this->email;
    }

    public function criteria()
    {
        return $this->criteria;
    }

    public function criteria_pretty($html = false)
    {
        $criteria = explode(' ', $this->criteria);
        $words = [];
        $spokenby = '';
        foreach ($criteria as $c) {
            if (preg_match('#^speaker:(\d+)#', $c, $m)) {
                $MEMBER = new MEMBER(['person_id' => $m[1]]);
                $spokenby = $MEMBER->full_name();
            } else {
                $words[] = $c;
            }
        }
        $criteria = '';
        if (count($words)) {
            $criteria .= ($html ? '<li>' : '* ').'Containing the '.make_plural('word', count($words)).': '.implode(' ', $words).($html ? '</li>' : '')."\n";
        }
        if ($spokenby) {
            $criteria .= ($html ? '<li>' : '* ')."Spoken by $spokenby".($html ? '</li>' : '')."\n";
        }

        return $criteria;
    }

    public function deleted()
    {
        return $this->deleted;
    }

    public function confirmed()
    {
        return $this->confirmed;
    }

    // PRIVATE FUNCTIONS BELOW... ////////////////.

    // End USER class.
}
