<?php

/**
 * @file
 * The alerts view.
 */

require_once __DIR__ . '/../../../../bootstrap.php';
require_once __DIR__ . '/../../../Support/ViewTestCase.php';

uses(ViewTestCase::class);

$hostile = '"><script>alert(1)</script>';

describe('admin.alerts', function () use ($hostile) {
    beforeEach(function () use ($hostile) {
        $this->view = $this->view('admin.alerts', [
            'totals' => [['Total', 1]],
            'lists' => ['Active alerts' => [['who' => $hostile, 'url' => null, 'description' => "containing the word '" . $hostile . "'", 'created' => '', 'domain' => 'Not checked']]],
            'domain_filters' => [['All', '/admin/alerts.php', true], ['Disposable', '/admin/alerts.php?domain=disposable', false]],
            'email_sort_url' => '/admin/alerts.php?domain=relay',
            'created_sort_url' => '/admin/alerts.php?o=c&domain=relay',
        ]);
    });

    it('draws no script tag', function () {
        $this->view->assertDontSee('<script>', false);
    });

    it('escapes the email', function () use ($hostile) {
        $this->view->assertSee($hostile);
    });

    it('escapes the described criteria', function () use ($hostile) {
        $this->view->assertSee("the word '" . $hostile . "'");
    });

    it('links the email heading to the default order, keeping the domain filter', function () {
        $this->view->assertSee('href="/admin/alerts.php?domain=relay">Email</a>', false);
    });

    it('links the created heading to the date order, keeping the domain filter', function () {
        $this->view->assertSee('href="/admin/alerts.php?o=c&amp;domain=relay">Created</a>', false);
    });

    it('links to each email domain filter', function () {
        $this->view->assertSee('href="/admin/alerts.php?domain=disposable"', false);
    });

    it('shows what UserCheck found for the domain', function () {
        $this->view->assertSee('Not checked');
    });
});
