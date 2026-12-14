<?php

namespace OpenAustralia\TWFY\Admin;

use OpenAustralia\TWFY\AlertStats;
use OpenAustralia\TWFY\EmailDomains\DomainFilter;
use OpenAustralia\TWFY\Models\Alert;

/**
 * The admin reports on email alerts.
 */
class AlertsController extends AdminController {

    /**
     * Every alert, grouped by whether it is active, deleted or unconfirmed.
     */
    public function index(): void {
        $this->page('admin_alerts', function () {
            $byCreated = ($_GET['o'] ?? '') === 'c';
            $order = $byCreated ? 'created' : 'email';
            $domain = DomainFilter::fromQuery($_GET);
            $describe = fn (string $criteria): string => (new \SEARCHENGINE($criteria))->query_description_long();

            $lists = [];
            foreach (['Active alerts' => Alert::active(), 'Deleted alerts' => Alert::deletedAlerts(), 'Unconfirmed alerts' => Alert::unconfirmedAlerts()] as $title => $alerts) {
                $lists[$title] = AlertStats::listRows(DomainFilter::apply($alerts, $domain), $order, $describe, fn (int $id): string => $this->userUrl($id));
            }

            $choices = [['All', $this->adminUrl('alerts.php', ['o' => $byCreated ? 'c' : null]), $domain === '']];
            foreach (DomainFilter::FILTERS as $key => $label) {
                $choices[] = [$label, $this->adminUrl('alerts.php', ['o' => $byCreated ? 'c' : null, 'domain' => $key]), $domain === $key];
            }

            return $this->view('admin.alerts', [
                'totals' => AlertStats::totals(),
                'lists' => $lists,
                'domain_filters' => $choices,
                'email_sort_url' => $this->adminUrl('alerts.php', ['domain' => $domain]),
                'created_sort_url' => $this->adminUrl('alerts.php', ['o' => 'c', 'domain' => $domain]),
            ]);
        });
    }

    /**
     * Who signs up for alerts, and what for.
     */
    public function stats(): void {
        $this->page('alert_stats', function () {
            $name_for = function (int $person_id): ?string {
                $member = new \MEMBER(['person_id' => $person_id]);
                return $member->valid ? $member->full_name() : null;
            };

            return $this->view('admin.alert_stats', [
                'separate' => AlertStats::probablySeparateSignupRows(),
                'speakers' => AlertStats::speakerRows($name_for),
                'keywords' => AlertStats::keywordRows(),
            ]);
        });
    }

}
