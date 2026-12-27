<?php

namespace OpenAustralia\TWFY\Admin;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Password;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\UserRoles;

/**
 * The admin page of one user's details, which a Superuser can change. The users list opens the form in a dialog.
 */
class UserEditController extends AdminController
{
    private const EDIT = 'user-edit';

    private const DELETE = 'user-delete';

    private const RESTORE = 'user-restore';

    private const PASSWORD_RESET = 'password-reset';

    /**
     * What a change came to, by the ?result= that says so. The users list shows these too.
     */
    public const RESULTS = [
        'saved' => ['text' => 'The details were saved.', 'good' => true],
        'deleted' => ['text' => 'The user was deleted.', 'good' => true],
        'not-deleted' => ['text' => 'The user was not deleted. Please try again.', 'good' => false],
        'restored' => ['text' => 'The user was restored.', 'good' => true],
        'not-restored' => ['text' => 'The user was not restored. Please try again.', 'good' => false],
        'reset-sent' => ['text' => 'We sent the password reset email.', 'good' => true],
        'reset-wait' => ['text' => 'They were sent a password reset email less than a minute ago. Please wait a minute before sending another.', 'good' => false],
        'reset-failed' => ['text' => 'The password reset email was not sent. Please try again.', 'good' => false],
    ];

    /**
     * The longest a name or email address can be, as the users table stores them.
     */
    private const MAX_LENGTH = 255;

    /**
     * Why the posted form wasn't saved, by field.
     *
     * @var array<string, string>
     */
    private array $errors = [];

    /**
     * What was posted, to show the form again with it.
     *
     * @var array<string, mixed>
     */
    private array $posted = [];

    /**
     * Saves the posted details, deletes or restores the user or sends a password reset email, and says where to go next.
     *
     * Checks admin access itself, as the change happens before the page is drawn and so before PAGE::page_start()
     * turns anyone away.
     *
     * @return string|null
     *                     The address to redirect to after saving, or null to draw the page, with any errors.
     */
    public function update(): ?string
    {
        global $THEUSER;

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ! self::isSuperuser()) {
            return null;
        }
        $user = self::target();
        if ($user === null) {
            return null;
        }
        $result = match ($_POST['do'] ?? '') {
            self::DELETE => self::delete($user),
            self::RESTORE => self::restore($user),
            self::PASSWORD_RESET => self::sendPasswordReset($user),
            default => null,
        };
        if ($result !== null) {
            return $this->adminUrl('user.php', ['u' => $user->user_id, 'result' => $result]);
        }
        if (! self::tokenMatches(self::EDIT, $user->user_id)) {
            $this->errors['form'] = 'The form had expired. Please try again.';

            return null;
        }

        $this->posted = [
            'firstname' => trim((string) ($_POST['firstname'] ?? '')),
            'lastname' => trim((string) ($_POST['lastname'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'confirmed' => ($_POST['confirmed'] ?? '') === 'on',
            'optin' => ($_POST['optin'] ?? '') === 'on',
        ];
        $role = isset($_POST['new_role']) ? (string) $_POST['new_role'] : null;
        $this->errors = $this->check($user, $role);
        if ($this->errors !== []) {
            return null;
        }

        $changes = $this->posted;
        try {
            $user->getConnection()->transaction(function () use ($user, $changes, $role): void {
                if ($changes['email'] !== $user->email) {
                    $user->alerts()->update(['email' => $changes['email']]);
                    $changes['pending_email'] = null;
                }
                $user->fill($changes)->save();
                if ($role !== null) {
                    UserRoles::change((int) $GLOBALS['THEUSER']->user_id(), 'Superuser', $user->user_id, $role);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Someone took the address after the check above.
            $this->errors['email'] = 'Someone else already has this email address';

            return null;
        }

        return $this->adminUrl('user.php', ['u' => $user->user_id, 'result' => 'saved']);
    }

    /**
     * Marks the user deleted and signs them out. Nobody deletes themselves, so there is always a Superuser.
     *
     * @return string
     *                A key of RESULTS.
     */
    private static function delete(User $user): string
    {
        if (self::isSelf($user) || ! self::tokenMatches(self::DELETE, $user->user_id)) {
            return 'not-deleted';
        }
        $user->update(['deleted' => true]);
        $user->signOutEverywhere();

        return 'deleted';
    }

    /**
     * Lets a deleted user sign in again.
     *
     * @return string
     *                A key of RESULTS.
     */
    private static function restore(User $user): string
    {
        if (! self::tokenMatches(self::RESTORE, $user->user_id)) {
            return 'not-restored';
        }
        $user->update(['deleted' => false]);

        return 'restored';
    }

    /**
     * Emails the user a link for choosing a new password, as "Forgot your password?" does.
     *
     * @return string
     *                A key of RESULTS.
     */
    private static function sendPasswordReset(User $user): string
    {
        if ($user->deleted || ! self::tokenMatches(self::PASSWORD_RESET, $user->user_id)) {
            return 'reset-failed';
        }

        $result = Password::sendResetLink(['user_id' => $user->user_id], function (User $user, string $token): string {
            if ($user->sendPasswordResetNotification($token)) {
                return 'reset-sent';
            }
            // Without its token, a failed email doesn't make the next try wait a minute.
            Password::deleteToken($user);

            return 'reset-failed';
        });

        return match ($result) {
            Password::RESET_THROTTLED => 'reset-wait',
            Password::INVALID_USER => 'reset-failed',
            default => $result,
        };
    }

    /**
     * The user's details, as a form for a Superuser, or the question before deleting or restoring them or resetting their password.
     */
    public function edit(): void
    {
        $this->page('admin_user', function () {
            $user = self::target();
            $canEdit = self::isSuperuser();
            $action = $canEdit && $user !== null ? self::confirming($user) : null;
            if ($action !== null) {
                return $this->view('admin.user-confirm', [
                    'user' => $user,
                    'deleting' => $action === self::DELETE,
                    'restoring' => $action === self::RESTORE,
                    'action' => $action,
                    'token' => self::token($action, $user->user_id),
                    'form_url' => $this->adminUrl('user.php', ['u' => $user->user_id]),
                    'users_url' => $this->adminUrl('users.php'),
                ]);
            }

            return $this->view('admin.user', [
                'user' => $user,
                'values' => $user === null ? [] : $this->posted + [
                    'firstname' => $user->firstname,
                    'lastname' => $user->lastname,
                    'email' => $user->email,
                    'confirmed' => (bool) $user->confirmed,
                    'optin' => (bool) $user->optin,
                ],
                'errors' => $this->errors,
                'role' => (string) ($_POST['new_role'] ?? $user?->status),
                'roles' => $canEdit && $user !== null && ! self::isSelf($user) ? User::ROLES : [],
                'result' => $this->errors === [] ? self::RESULTS[(string) ($_GET['result'] ?? '')] ?? null : null,
                'can_edit' => $canEdit,
                'token' => $canEdit && $user !== null ? self::token(self::EDIT, $user->user_id) : '',
                'form_url' => $user === null ? '' : $this->adminUrl('user.php', ['u' => $user->user_id]),
                'users_url' => $this->adminUrl('users.php'),
            ]);
        });
    }

    /**
     * What ?do= asks to confirm, or null for the edit form.
     */
    private static function confirming(User $user): ?string
    {
        return match (true) {
            (bool) $user->deleted => ($_GET['do'] ?? '') === 'restore' ? self::RESTORE : null,
            ($_GET['do'] ?? '') === 'delete' && ! self::isSelf($user) => self::DELETE,
            ($_GET['do'] ?? '') === 'reset-password' => self::PASSWORD_RESET,
            default => null,
        };
    }

    /**
     * What is wrong with the posted details, by field.
     *
     * @return array<string, string>
     *                               Empty when they can be saved.
     */
    private function check(User $user, ?string $role): array
    {
        $errors = [];
        if ($this->posted['firstname'] === '' && $this->posted['lastname'] === '') {
            $errors['firstname'] = 'Please enter a name';
        }
        foreach (['firstname', 'lastname'] as $field) {
            if (mb_strlen($this->posted[$field]) > self::MAX_LENGTH) {
                $errors[$field] = 'Please use '.self::MAX_LENGTH.' characters or fewer';
            }
        }
        if (mb_strlen($this->posted['email']) > self::MAX_LENGTH) {
            $errors['email'] = 'Please use '.self::MAX_LENGTH.' characters or fewer';
        } elseif (! validate_email($this->posted['email'])) {
            $errors['email'] = 'Please enter a valid email address';
        } elseif (User::emailTaken($this->posted['email'], $user->user_id)) {
            $errors['email'] = 'Someone else already has this email address';
        }
        if ($role !== null && self::isSelf($user)) {
            $errors['new_role'] = "You can't change your own role";
        } elseif ($role !== null && ! in_array($role, User::ROLES, true)) {
            $errors['new_role'] = 'Please choose a role';
        }

        return $errors;
    }

    /**
     * The user named by ?u=, or null for nobody.
     */
    private static function target(): ?User
    {
        $id = (string) ($_GET['u'] ?? '');

        return ctype_digit($id) ? User::find((int) $id) : null;
    }

    /**
     * Whether this is whoever is signed in. Nobody changes their own role, so there is always a Superuser.
     */
    private static function isSelf(User $user): bool
    {
        global $THEUSER;

        return (int) $THEUSER->user_id() === $user->user_id;
    }

    /**
     * Whether whoever is signed in may change other people's details.
     */
    private static function isSuperuser(): bool
    {
        global $THEUSER;

        return $THEUSER->isloggedin() && $THEUSER->is_able_to('viewadminsection') && $THEUSER->status() === 'Superuser';
    }

    /**
     * Whether the posted form carries the token for what it does to a user.
     */
    private static function tokenMatches(string $purpose, int $targetId): bool
    {
        $token = self::token($purpose, $targetId);

        return $token !== '' && hash_equals($token, (string) ($_POST['token'] ?? ''));
    }

    /**
     * A form's token for whoever is signed in, keyed to their password so another site can't make one, and to the
     * user being edited, so a token for one user is no good for another.
     */
    private static function token(string $purpose, int $targetId): string
    {
        global $THEUSER;
        $hash = (string) $THEUSER->password();

        return $hash === '' ? '' : UserRoles::token((int) $THEUSER->user_id(), $hash, $purpose.':'.$targetId);
    }
}
