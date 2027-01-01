<?php

namespace OpenAustralia\TWFY\Admin;

/**
 * The admin menus: Home, Reports and Admin in the drawer, and each section's own pages beside them.
 */
class Menu
{
    /**
     * Each section's icon and pages, by legacy page key. The first page is where the section opens. A page lists the
     * pages reached from it, which keep it marked in the menu.
     */
    private const SECTIONS = [
        'Reports' => ['icon' => 'statistics', 'pages' => [
            'admin_searchlogs' => [],
            'admin_popularsearches' => [],
            'admin_failedsearches' => [],
            'admin_statistics' => [],
            'admin_api_keys' => [],
            'admin_downloads' => [],
            'admin_proof' => ['admin_proof_year', 'admin_proof_errors'],
            'admin_photo_status' => [],
        ]],
        'Admin' => ['icon' => 'cog', 'pages' => [
            'admin_users' => ['admin_user'],
            'admin_features' => [],
            'admin_alerts' => ['alert_stats'],
            'admin_glossary' => [],
            'admin_glossary_pending' => [],
        ]],
    ];

    /**
     * Shorter names for pages whose titles are too long for a menu.
     */
    private const SHORT_TITLES = ['admin_popularsearches' => 'Popular searches'];

    public function __construct(private readonly \DATA $data, private readonly string $thisPage) {}

    /**
     * Home, then each section, for the drawer.
     *
     * @return list<array{title: string, url: string, icon: string, current: string|null}>
     */
    public function sections(): array
    {
        $links = [$this->link('admin_home')];
        foreach (self::SECTIONS as $title => ['icon' => $icon, 'pages' => $pages]) {
            $links[] = [
                'title' => $title,
                'url' => $this->url(array_key_first($pages)),
                'icon' => $icon,
                'current' => $title === $this->section() ? 'true' : null,
            ];
        }

        return $links;
    }

    /**
     * The section this page is in, or null for Home and the public pages.
     */
    public function section(): ?string
    {
        foreach (self::SECTIONS as $title => ['pages' => $pages]) {
            if (isset($pages[$this->thisPage]) || in_array($this->thisPage, array_merge(...array_values($pages)), true)) {
                return $title;
            }
        }

        return null;
    }

    /**
     * The pages in this page's section.
     *
     * @return list<array{title: string, url: string, icon: string, current: string|null}>
     */
    public function pages(): array
    {
        $links = [];
        foreach (self::SECTIONS[$this->section()]['pages'] ?? [] as $page => $below) {
            $links[] = $this->link($page, $below);
        }

        return $links;
    }

    /**
     * A page's link. 'current' is its aria-current value: "page" on the page itself, "true" on a page below it.
     *
     * @param  list<string>  $below
     * @return array{title: string, url: string, icon: string, current: string|null}
     */
    private function link(string $page, array $below = []): array
    {
        return [
            'title' => self::SHORT_TITLES[$page] ?? $this->data->page_metadata($page, 'title'),
            'url' => $this->url($page),
            'icon' => (string) $this->data->page_metadata($page, 'icon'),
            'current' => match (true) {
                $page === $this->thisPage => 'page',
                in_array($this->thisPage, $below, true) => 'true',
                default => null,
            },
        ];
    }

    private function url(string $page): string
    {
        return (new \URL($page))->generate('none');
    }
}
