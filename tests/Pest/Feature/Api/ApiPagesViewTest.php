<?php

/**
 * @file
 * The API's front page and its function docs pages.
 */

use OpenAustralia\TWFY\Enums\State;

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/ViewTestCase.php';
require_once __DIR__ . '/../../../../www/docs/api/api_functions.php';

uses(ViewTestCase::class);

/**
 * What api_front_page() gives the front page's view, with some values changed.
 *
 * @param array<string, mixed> $data
 *   Values to change.
 *
 * @return array<string, mixed>
 *   The view's data.
 */
function api_front_data(array $data = []): array {
    return $data + ['error' => '', 'methods' => api_get_methods(), 'signedIn' => false, 'states' => []];
}

describe('api.index', function () {
    it('links each function', function () {
        $this->view('api.index', api_front_data())->assertSee('href="/api/docs/getSenators"', false);
    });

    it('has no bindings section', function () {
        $this->view('api.index', api_front_data())->assertDontSee('Bindings');
    });

    it('shows an error escaped', function () {
        $this->view('api.index', api_front_data(['error' => 'Unknown function "<b>"']))->assertSee('Unknown function &quot;&lt;b&gt;&quot;', false);
    });

    it('offers a key when signed out', function () {
        $this->view('api.index', api_front_data())->assertSee('Get an API key');
    });

    it('links your keys when signed in', function () {
        $this->view('api.index', api_front_data(['signedIn' => true]))->assertSee('Your API keys');
    });

    describe('with the state parliaments flag', function () {
        it('lists each state for its licence', function () {
            $this->view('api.index', api_front_data(['states' => State::cases()]))->assertSee('Northern Territory');
        });
    });

    describe('without the state parliaments flag', function () {
        it('lists no state licences', function () {
            $this->view('api.index', api_front_data())->assertDontSee('Licence details to come');
        });
    });
});

describe('api.docs', function () {
    beforeEach(function () {
        $this->data = [
            'method' => 'getSenators',
            'methods' => api_get_methods(),
            'docs' => '<p>Fetch a list of Senators.</p>',
            'values' => ['date' => '', 'party' => '', 'state' => '<b>', 'search' => ''],
            'output' => 'js',
            'explorer' => '',
            'explorerUrl' => 'https://www.openaustralia.org.au/api/getSenators?output=js',
        ];
    });

    it('shows the function documentation', function () {
        $this->view('api.docs', $this->data)->assertSee('<p>Fetch a list of Senators.</p>', false);
    });

    it('fills in the explorer escaped', function () {
        $this->view('api.docs', $this->data)->assertSee('value="&lt;b&gt;"', false);
    });

    it('marks the current function', function () {
        $this->view('api.docs', $this->data)->assertSee('aria-current="page"', false);
    });

    it('hides the result before a call', function () {
        $this->view('api.docs', $this->data)->assertDontSee('What came back');
    });

    it('shows a result escaped', function () {
        $this->view('api.docs', ['explorer' => '{"name":"<b>"}'] + $this->data)->assertSee('{&quot;name&quot;:&quot;&lt;b&gt;&quot;}', false);
    });
});
