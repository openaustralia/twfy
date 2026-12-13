<?php

namespace OpenAustralia\TWFY\Admin;

use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\UserRoles;

/**
 * The admin page of features: switch each on or off for the whole site, and give a person their own setting.
 */
class FeaturesController extends AdminController {

    private const TOKEN_PURPOSE = 'admin-features';

    /**
     * What to say after a change, by result, and whether it went well.
     */
    private const RESULTS = [
        'site' => ['The site\'s setting was saved.', true],
        'override' => ['The person\'s setting was saved.', true],
        'removed' => ['The person\'s setting was removed. They follow the site again.', true],
        'no_user' => ['Nobody has joined with that email address.', false],
        'forbidden' => ['Only a Superuser can change features.', false],
        'bad_token' => ['The form had expired. Please try again.', false],
        'invalid' => ['That isn\'t a change we can make.', false],
    ];

    /**
     * Makes the change a form posted, and says where to go next.
     *
     * Checks admin access itself, as the change happens before the page is drawn and so before PAGE::page_start()
     * turns anyone away.
     *
     * @return string|null
     *   The address to redirect to, or null when nothing was posted.
     */
    public function update(): ?string {
        global $THEUSER;

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$THEUSER->isloggedin() || !$THEUSER->is_able_to('viewadminsection')) {
            return null;
        }

        return $this->adminUrl('features.php', ['result' => $this->apply()]);
    }

    /**
     * The features, with the site's setting for each, and everyone who has a setting of their own.
     */
    public function index(): void {
        $this->page('admin_features', function () {
            global $THEUSER;

            $superuser = $THEUSER->isloggedin() && $THEUSER->status() === 'Superuser';
            $result = self::RESULTS[(string) ($_GET['result'] ?? '')] ?? null;

            return $this->view('admin.features', [
                'features' => array_map(fn (string $name, string $label): array => ['name' => $name, 'label' => $label, 'on' => UserFeatures::siteEnabled($name)], array_keys(UserFeatures::all()), UserFeatures::all()),
                'overrides' => UserFeatures::overrides()->map(fn (array $override): array => [
                    'id' => $override['user']->user_id,
                    'name' => $override['user']->fullName(),
                    'url' => $this->userUrl($override['user']->user_id),
                    'email' => $override['user']->email,
                    'feature' => $override['feature'],
                    'label' => $override['label'],
                    'on' => $override['on'],
                ])->all(),
                'result' => $result === null ? null : ['text' => $result[0], 'good' => $result[1]],
                'can_edit' => $superuser,
                'token' => $superuser ? UserRoles::token((int) $THEUSER->user_id(), (string) $THEUSER->password(), self::TOKEN_PURPOSE) : '',
                'form_url' => $this->adminUrl('features.php'),
            ]);
        });
    }

    /**
     * Makes the posted change, and returns what happened, as a key of RESULTS.
     */
    private function apply(): string {
        $feature = (string) ($_POST['feature'] ?? '');
        $on = ($_POST['state'] ?? '') === 'on';

        return $this->refusal($feature) ?? match ((string) ($_POST['action'] ?? '')) {
            'site' => $this->setSite($feature, $on),
            'override' => $this->setOverride($feature, $on),
            'remove' => $this->removeOverride($feature),
            default => 'invalid',
        };
    }

    /**
     * Why the posted change can't be made, as a key of RESULTS, or null when it can.
     */
    private function refusal(string $feature): ?string {
        global $THEUSER;

        $token = UserRoles::token((int) $THEUSER->user_id(), (string) $THEUSER->password(), self::TOKEN_PURPOSE);
        return match (true) {
            $THEUSER->status() !== 'Superuser' => 'forbidden',
            !hash_equals($token, (string) ($_POST['token'] ?? '')) => 'bad_token',
            !array_key_exists($feature, UserFeatures::all()) => 'invalid',
            default => null,
        };
    }

    /**
     * Sets a feature on or off for the whole site.
     */
    private function setSite(string $feature, bool $on): string {
        UserFeatures::setSite($feature, $on);
        return 'site';
    }

    /**
     * Gives the person with the posted email address their own setting of a feature.
     */
    private function setOverride(string $feature, bool $on): string {
        $user = User::where('email', trim((string) ($_POST['email'] ?? '')))->first();
        if ($user === null) {
            return 'no_user';
        }
        UserFeatures::setOverride($user, $feature, $on);
        return 'override';
    }

    /**
     * Removes the posted person's own setting of a feature, so they follow the site's again.
     */
    private function removeOverride(string $feature): string {
        $user = User::find((int) ($_POST['user_id'] ?? 0));
        if ($user === null) {
            return 'invalid';
        }
        UserFeatures::removeOverride($user, $feature);
        return 'removed';
    }

}
