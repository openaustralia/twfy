<?php

/**
 * @file
 * Where the menu's sign-in links lead from an address the site doesn't have, with the real header around the page.
 */

require_once __DIR__ . '/../../PageRenderingIntegrationTestCase.php';

uses(PageRenderingIntegrationTestCase::class);

describe('the page for an address the site lacks', function () {
    it('has sign-in links that don\'t come back', function (string $uri) {
        $page = $this->renderPage(__DIR__ . '/../../../www/docs/laravel.php', uri: $uri);

        expect($page)->toMatchArray(['status' => 404])
          ->and($page['output'])->toContain('href="/user/login/"', 'href="/user/?pg=join"');
    })->with([
        'a missing feed' => '/rss/mp/10970.rdf',
        'a mangled sign-in link' => '/user/login/%3Fret=/rss/mp/10970.rdf',
    ]);
});

describe('a page the site has', function () {
    it('has a login link that comes back', function () {
        $page = $this->renderPage(__DIR__ . '/../../../www/docs/laravel.php', uri: '/help/');

        expect($page['output'])->toContain('href="/user/login/?ret=%2Fhelp%2F"');
    });
});
