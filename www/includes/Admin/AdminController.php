<?php

namespace OpenAustralia\TWFY\Admin;

use Illuminate\Contracts\View\View;

/**
 * What the admin pages share: the legacy page layout around a Blade view.
 *
 * A subclass fetches what a page shows and hands it to view(). Blade escapes every {{ }}, so a page never builds
 * HTML out of data.
 */
abstract class AdminController
{
    /**
     * Draws a whole admin page, with the admin menu beside it.
     *
     * @param  string  $thisPage
     *                            The legacy page key, which the layout uses for its title and the menu.
     * @param  \Closure(): View  $action
     *                                    Builds the view to show. It only runs once the visitor is known to be an admin.
     */
    protected function page(string $thisPage, \Closure $action): void
    {
        global $PAGE, $DATA, $this_page;

        $this_page = $thisPage;

        // page_start() turns away anyone who is not an admin, so nothing is read before it.
        $PAGE->page_start();
        $menu = new Menu($DATA, $thisPage);
        echo '<div class="flex-1 md:flex">';
        if ($menu->section() !== null) {
            echo $this->view('layout.admin-section-menu', ['section' => $menu->section(), 'links' => $menu->pages()])->render();
        }
        echo '<div class="min-w-0 flex-1 px-4 pb-12 pt-4 md:px-8">';
        echo $this->view('layout.admin-title', ['title' => $DATA->page_metadata($thisPage, 'title'), 'icon' => (string) $DATA->page_metadata($thisPage, 'icon')])->render();
        echo $action()->render();
        echo '</div></div>';
        $PAGE->page_end();
    }

    /**
     * A Blade view from www/resources/views.
     *
     * @param  string  $name
     *                        The view's name, such as admin.popularsearches.
     * @param  array<string, mixed>  $data
     *                                      What the view can use.
     */
    protected function view(string $name, array $data = []): View
    {
        return twfy_laravel()->make('view')->make($name, $data);
    }

    /**
     * The address of an admin page, with only the parameters that have a value. Not encoded for HTML.
     *
     * @param  string  $page
     *                        The file name in the admin folder, such as proof_year.php.
     * @param  array<string, int|string|null>  $params
     *                                                  The query parameters.
     */
    protected function adminUrl(string $page, array $params = []): string
    {
        $query = http_build_query(array_filter($params, fn ($value): bool => $value !== null && $value !== ''));

        return '/admin/'.$page.($query === '' ? '' : '?'.$query);
    }

    /**
     * The address of a user's admin page, as nobody's details are public.
     *
     * @param  array<string, string|null>  $params
     *                                              More query parameters.
     */
    protected function userUrl(int $user_id, array $params = []): string
    {
        return $this->adminUrl('user.php', ['u' => $user_id] + $params);
    }

    /**
     * Whether whoever is signed in may change other people's details.
     */
    protected static function isSuperuser(): bool
    {
        global $THEUSER;

        return $THEUSER->isloggedin() && $THEUSER->is_able_to('viewadminsection') && $THEUSER->status() === 'Superuser';
    }
}
