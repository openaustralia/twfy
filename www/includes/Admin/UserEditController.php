<?php

namespace OpenAustralia\TWFY\Admin;

use Illuminate\Database\UniqueConstraintViolationException;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\UserRoles;

/**
 * The admin page of one user's details, which a Superuser can change. Roles are changed on the users list, which
 * records each change.
 */
class UserEditController extends AdminController
{
    private const TOKEN_PURPOSE = 'user-edit';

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
     * Saves the posted details, and says where to go next.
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
        $token = self::token($user->user_id);
        if ($token === '' || ! hash_equals($token, (string) ($_POST['token'] ?? ''))) {
            $this->errors['form'] = 'The form had expired. Please try again.';

            return null;
        }

        $this->posted = [
            'firstname' => trim((string) ($_POST['firstname'] ?? '')),
            'lastname' => trim((string) ($_POST['lastname'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'confirmed' => ($_POST['confirmed'] ?? '') === 'on',
            'deleted' => ($_POST['deleted'] ?? '') === 'on',
            'optin' => ($_POST['optin'] ?? '') === 'on',
        ];
        $password = (string) ($_POST['password'] ?? '');
        $this->errors = $this->check($user, $password, (string) ($_POST['password_confirmation'] ?? ''));
        if ($this->errors !== []) {
            return null;
        }

        $changes = $this->posted;
        if ($password !== '') {
            $changes['password'] = User::hashPassword($password);
        }
        try {
            $user->getConnection()->transaction(function () use ($user, $changes): void {
                if ($changes['email'] !== $user->email) {
                    $user->alerts()->update(['email' => $changes['email']]);
                    $changes['pending_email'] = null;
                }
                $user->fill($changes)->save();
            });
        } catch (UniqueConstraintViolationException) {
            // Someone took the address after the check above.
            $this->errors['email'] = 'Someone else already has this email address';

            return null;
        }

        if ($changes['deleted'] || $password !== '') {
            // A Superuser changing their own password keeps the session they're in.
            $keep = ! $changes['deleted'] && (int) $THEUSER->user_id() === $user->user_id ? twfy_laravel_session()->getId() : null;
            $user->signOutEverywhere($keep);
        }

        return $this->adminUrl('user.php', ['u' => $user->user_id, 'result' => 'saved']);
    }

    /**
     * The user's details, as a form for a Superuser.
     */
    public function edit(): void
    {
        $this->page('admin_user', function () {
            $user = self::target();
            $canEdit = self::isSuperuser();

            return $this->view('admin.user', [
                'user' => $user,
                'values' => $user === null ? [] : $this->posted + [
                    'firstname' => $user->firstname,
                    'lastname' => $user->lastname,
                    'email' => $user->email,
                    'confirmed' => (bool) $user->confirmed,
                    'deleted' => (bool) $user->deleted,
                    'optin' => (bool) $user->optin,
                ],
                'errors' => $this->errors,
                'saved' => ($_GET['result'] ?? '') === 'saved' && $this->errors === [],
                'can_edit' => $canEdit,
                'token' => $canEdit && $user !== null ? self::token($user->user_id) : '',
                'form_url' => $user === null ? '' : $this->adminUrl('user.php', ['u' => $user->user_id]),
                'users_url' => $this->adminUrl('users.php'),
            ]);
        });
    }

    /**
     * What is wrong with the posted details, by field.
     *
     * @return array<string, string>
     *                               Empty when they can be saved.
     */
    private function check(User $user, string $password, string $confirmation): array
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
        if ($password !== '' && ($problem = User::passwordProblem($password)) !== null) {
            $errors['password'] = $problem;
        } elseif ($password !== $confirmation) {
            $errors['password'] = "The passwords don't match";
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
     * Whether whoever is signed in may change other people's details.
     */
    private static function isSuperuser(): bool
    {
        global $THEUSER;

        return $THEUSER->isloggedin() && $THEUSER->is_able_to('viewadminsection') && $THEUSER->status() === 'Superuser';
    }

    /**
     * The form's token for whoever is signed in, keyed to their password so another site can't make one, and to the
     * user being edited, so a token for one user is no good for another.
     */
    private static function token(int $targetId): string
    {
        global $THEUSER;
        $hash = (string) $THEUSER->password();

        return $hash === '' ? '' : UserRoles::token((int) $THEUSER->user_id(), $hash, self::TOKEN_PURPOSE.':'.$targetId);
    }
}
