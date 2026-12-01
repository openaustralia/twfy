<?php

/**
 * @file
 * The old help page files, which now hand the request to Laravel, run the way Apache runs them: each in its own
 * process, with the address the visitor asked for.
 */

require_once __DIR__ . '/../../../PageRenderingIntegrationTestCase.php';

uses(PageRenderingIntegrationTestCase::class);

const HELP_DOCS = __DIR__ . '/../../../../www/docs';

dataset('help_entry_points', [
    'help' => ['/help/index.php', '/help/', 'Answers to your questions'],
    "help on a phone, where production's rewrite names mobile.php" => ['/help/mobile.php', '/help/mobile.php', 'Answers to your questions'],
    'link to us' => ['/help/linktous/index.php', '/help/linktous/', 'Link to us'],
    'about' => ['/about/index.php', '/about/', 'About us'],
    'contact' => ['/contact/index.php', '/contact/', 'Contact OpenAustralia.org'],
    'get involved' => ['/getinvolved/index.php', '/getinvolved/', 'Contribute to OpenAustralia.org'],
    'house rules' => ['/houserules/index.php', '/houserules/', 'House rules'],
    'privacy' => ['/privacy/index.php', '/privacy/', 'Privacy Policy'],
]);

describe('an old help page file', function () {
    it('answers with its page', function (string $file, string $uri, string $heading) {
        $page = $this->renderPage(HELP_DOCS . $file, 'GET', [], [], [], $uri, true);

        expect($page['status'])->toBe(200)
          ->and($page['stderr'])->not->toContain('Fatal')
          ->and($page['output'])->toContain($heading);
    })->with('help_entry_points');
});

describe('the search tips for the legacy search page', function () {
    it('draw the help.search-tips view', function () {
        ob_start();
        include __DIR__ . '/../../../../www/includes/easyparliament/staticpages/search_help.php';

        expect(ob_get_clean())->toContain('Search');
    });
});
