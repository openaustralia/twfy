<?php

/**
 * @file
 * NO HTML IN THIS FILE!!
 *
 * This file contains USER and THEUSER classes.
 *
 * It automatically instantiates a $THEUSER global object. This refers to the person actually viewing the site. If Laravel has them signed in, $THEUSER's data will be fetched from the DB and they will be logged in. Otherwise they will have a minimum access level and will not be logged in.
 *
 *
 * The USER class allows us to fetch and alter data about any user (rather than $THEUSER).
 *
 * To create a new user do:
 * $USER = new USER;
 * $USER->init($user_id);
 *
 * You can then access all the user's variables with appropriately named functions, such as:
 * $USER->user_id();
 * $USER->email();
 * etc. Don't access the variables directly because I think that's bad.
 *
 *
 *
 * USER is extended into the THEUSER class which is used only for the person currently using the site. ie, it adds functions for checking log in status, etc.
 *
 *
 * GUESTUSER:
 * In the database there should be a user with an id of 0 and a status of 'Viewer' (and probably a name of 'Guest').
 *
 *
 *
 * Laravel keeps who is signed in (docs/adr/0002-laravel-auth-replaces-homegrown-sign-in.md). Fortify handles the login page, and JoinController adds new users.
 *
 *
 * Functions here:
 *
 * USER
 * init()                Send it a user id to fetch data from DB.
 * id_exists()            Checks if a user_id is valid.
 * is_able_to()        Is the user allowed to perform this action?
 * possible_statuses()    Return an array of the possible security statuses for users.
 * Accessor functions for each object variable (eg, user_id()  ).
 *
 * THEUSER
 * THEUSER()            Constructor that logs in if Laravel has them signed in.
 * isloggedin()        Check if the user is logged in or not.
 */

require_once __DIR__ . '/../request.php';

use OpenAustralia\TWFY\Models\User as UserModel;

/**
 *
 */
class USER {


    /**
     * So we have an ID for non-logged in users reporting comments etc.
     */
    public $user_id = "0";
    public $firstname = "Guest";    /**
                                     * So we have something to print for non-logged in users.
                                     */
    public $lastname = "";
    /**
     * This will be a crypt()ed version of a plaintext pw.
     */
    public $password = "";
    public $email = "";
    public $constituency = "";
    /**
     * Last time the logged-in user loaded a page (GMT).
     */
    public $lastvisit = "";
    public $registrationtime = "";    /**
                                       * When they registered (GMT).
                                       */
    public $registrationip = "";    /**
                                     * Where they registered from.
                                     */
    /**
     * Boolean - Do they want emails from us?
     */
    public $optin = "";
    public $deleted = "";            /**
                                      * User can't log in or have their info displayed.
                                      */
    /**
     * Boolean - Has the user confirmed via email?
     */
    public $confirmed = '';
    /**
     * Don't use the status to check access privileges - use the is_able_to() function.
     */
    public $status = "Viewer";
    public $registrationtoken = "";

    // If you add more user variables above you should also:
    // * Add accessor functions way down below...

    /**
     * Change things in the add/edit/view user page.
     */
    public function __construct() {
    }

    /**
     *
     */
    public function init(int $user_id): bool {
        // Pass it a user id and it will fetch the user's data from the db
        // and put it all in the appropriate variables.
        // Returns true if we've found user_id in the DB, false otherwise.

        $user = UserModel::find($user_id);

        if ($user) {
            // We've got a user, so set them up.

            $this->user_id = $user_id;
            $this->firstname = $user->firstname;
            $this->lastname = $user->lastname;
            $this->password = $user->password;
            $this->email = $user->email;
            $this->constituency = $user->constituency;
            $this->lastvisit = $user->lastvisit;
            $this->registrationtime = $user->registrationtime;
            $this->registrationip = $user->registrationip;
            $this->optin = $user->optin == 1 ? true : false;
            $this->status = $user->status;
            $this->deleted = $user->deleted == 1 ? true : false;
            $this->confirmed = $user->confirmed == 1 ? true : false;

            return true;

        } else {
            return false;
        }

    }

    /**
     *
     */
    public function id_exists(int $user_id): bool {
        // Returns true if there's a user with this user_id.

        return UserModel::where('user_id', $user_id)->exists();

    }

    /**
     *
     */
    public function is_able_to($action) {
        // Call this function to find out if a user is allowed to do something.
        // It uses the user's status to return true or false.
        // Possible actions:
        // "addcomment"
        // "reportcomment"
        // "edituser".
        global $PAGE;

        $status = $this->status();

        switch ($action) {

            // You can add more below as they're needed...
            // But keep them in alphabetical order!

            // Post comments.
            case "addcomment":

                switch ($status) {
                    case "User":
                      return true;

                    case "Moderator":
                      return true;

                    case "Administrator":
                      return true;

                    case "Superuser":
                      return true;

                    case "Viewer":
                      return false;
                }
              return false;

            // Add Glossary terms.
            case "addterm":
                switch ($status) {
                    case "User":
                      return true;

                    case "Moderator":
                      return true;

                    case "Administrator":
                      return true;

                    case "Superuser":
                      return true;

                    case "Viewer":
                      return false;
                }
              return false;

            // Delete comments.
            case "deletecomment":

                switch ($status) {
                    case "User":
                      return false;

                    case "Moderator":
                      return true;

                    case "Administrator":
                      return true;

                    case "Superuser":
                      return true;

                    case "Viewer":
                      return false;
                }
              return false;

            case "edituser":

                switch ($status) {
                    case "User":
                      return false;

                    case "Moderator":
                      return false;

                    case "Administrator":
                      return false;

                    case "Superuser":
                      return true;

                    case "Viewer":
                      return false;
                }
              return false;

            // Report a comment for moderation.
            case "reportcomment":
                switch ($status) {
                    case "User":
                      return true;

                    case "Moderator":
                      return true;

                    case "Administrator":
                      return true;

                    case "Superuser":
                      return true;

                    case "Viewer":
                      return true;
                }
              return true;

            // Access pages in the Admin section.
            case "viewadminsection":

                switch ($status) {
                    case "User":
                      return false;

                    case "Moderator":
                      return false;

                    case "Administrator":
                      return true;

                    case "Superuser":
                      return true;

                    case "Viewer":
                      return false;
                }
              return false;

            // Rate hansard things interesting/not.
            case "voteonhansard":
                /* Everyone */
              return true;

            default:
                $PAGE->error_message("You need to set permissions for '$action'!");
              return false;

        }

    }

    // Same for every user...
    // Just returns an array of the possible statuses a user could have.

    /**
     * Handy for forms where you edit/view users etc.
     */
    public function possible_statuses() {
        return UserModel::ROLES;
    }

    /**
     * Functions for accessing the user's variables.
     */
    public function user_id() {
        return $this->user_id;
    }

    /**
     *
     */
    public function firstname() {
        return $this->firstname;
    }

    /**
     *
     */
    public function lastname() {
        return $this->lastname;
    }

    /**
     *
     */
    public function password() {
        return $this->password;
    }

    /**
     *
     */
    public function email() {
        return $this->email;
    }

    /**
     *
     */
    public function constituency() {
        return $this->constituency;
    }

    /**
     *
     */
    public function lastvisit() {
        return $this->lastvisit;
    }

    /**
     *
     */
    public function registrationtime() {
        return $this->registrationtime;
    }

    /**
     *
     */
    public function registrationip() {
        return $this->registrationip;
    }

    /**
     *
     */
    public function optin() {
        return $this->optin;
    }

    // Don't use the status to check access privileges - use the is_able_to() function.
    // But you might use status() to return text to display, describing a user.
    // We can then change what status() does in the future if our permissions system.

    /**
     * Changes.
     */
    public function status() {
        return $this->status;
    }

    /**
     *
     */
    public function deleted() {
        return $this->deleted;
    }

    /**
     *
     */
    public function confirmed() {
        return $this->confirmed;
    }

    /**
     *
     */
    public function constituency_is_set() {
        if ($this->constituency != '') {
            return true;
        } else {
            return false;
        }
    }

}
/**
 * End USER class.
 */

/**
 * Handles all the login/out functionality and checking for the user
 * who is using the site right NOW. Yes, them, over there.
 */
class THEUSER extends USER {

    /**
     * This will become true if all goes well...
     */
    public $loggedin = false;

    /**
     *
     */
    public function __construct() {
        // This function is run automatically when a THEUSER
        // object is instantiated.

        // Set up $this->db.
        parent::__construct();

        // Laravel keeps who is signed in, in its session or its "remember me" cookie (docs/adr/0002).
        $user = twfy_laravel_user();

        if ($user && !$user->deleted && $this->init((int) $user->user_id)) {
            twfy_debug("THEUSER init SUCCEEDED", "setting as logged in");
            $this->loggedin = true;
        } else {
            twfy_debug("THEUSER init FAILED", "no signed-in user");
            $this->loggedin = false;
        }

        if (!$this->loggedin) {
            $this->forget();
        }

        // If a user is logged in they *might* have set their own constituency.
        // If they aren't logged in, or they haven't set one, then we may
        // have set a constituency for them when they searched for their MP.
        // If so, we'll use that as $this->consitutuency.
        if ($this->constituency == '') {
            if (get_cookie_var(CONSTITUENCY_COOKIE) != '') {
                $constituency = get_cookie_var(CONSTITUENCY_COOKIE);
                $this->set_constituency_cookie($constituency);
            }
        }

        $this->update_lastvisit();

    } // End THEUSER()

    /**
     * Goes back to an anonymous Viewer.
     *
     * init() loads a user's role and password hash even when they turn out to be deleted, and status() and
     * is_able_to() don't look at $loggedin, so nothing from a failed sign-in may be kept.
     */
    private function forget(): void {
        foreach (get_class_vars(USER::class) as $name => $default) {
            $this->$name = $default;
        }
    }

    /**
     *
     */
    public function update_lastvisit() {

        if ($this->isloggedin()) {
            // Set last_visit to now.
            $date_now = gmdate("Y-m-d H:i:s");
            UserModel::where('user_id', $this->user_id())->update([
                'lastvisit' => $date_now,
            ]);

            $this->lastvisit = $date_now;
        }
    }

    // For completeness, but it's better to call $this->isloggedin()

    /**
     * If you want to check the log in status.
     */
    public function loggedin() {
        return $this->loggedin;
    }

    /**
     *
     */
    public function isloggedin() {
        // Call this function to check if the user is successfully logged in.

        if ($this->loggedin()) {
            twfy_debug("THEUSER", "isloggedin: true");
            return true;
        } else {
            twfy_debug("THEUSER", "isloggedin: false");
            return false;
        }
    }

    /**
     *
     */
    public function set_constituency_cookie($constituency) {
        $this->constituency = $constituency;
        // If in debug mode.
        if (!headers_sent()) {
            setcookie(CONSTITUENCY_COOKIE, $constituency, time() + 7 * 86400, "/", COOKIEDOMAIN);
        }
        twfy_debug('USER', "Set the cookie named '" . CONSTITUENCY_COOKIE . " to '$constituency' for " . COOKIEDOMAIN . " domain");
    }

}

// Yes, we instantiate a new global $THEUSER object when every page loads.
$THEUSER = new THEUSER();
