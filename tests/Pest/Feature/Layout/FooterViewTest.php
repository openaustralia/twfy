<?php

/**
 * @file
 * The site-wide footer, which PAGE::content_end() draws on every page.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/ViewTestCase.php';

uses(ViewTestCase::class);

/**
 * The footer, with no help or developer links unless given.
 */
function footer_spec(array $helpLinks = [], array $devLinks = []): string {
    return view('layout.footer', ['helpLinks' => $helpLinks, 'devLinks' => $devLinks])->render();
}

describe('the footer', function () {
    describe('with links', function () {
        beforeEach(function () {
            $this->html = footer_spec(
                ['<a href="/about/">About us</a>', 'Contact OpenAustralia.org'],
                ['<a href="/api/">API</a> / <a href="https://data.openaustralia.org.au">XML</a>']
            );
        });

        it('prints a help link as given', function () {
            expect($this->html)->toContain('<li><a href="/about/">About us</a></li>');
        });

        it('prints an unlinked help title', function () {
            expect($this->html)->toContain('<li>Contact OpenAustralia.org</li>');
        });

        it('prints a developer link as given', function () {
            expect($this->html)->toContain('<a href="/api/">API</a> / <a href="https://data.openaustralia.org.au">XML</a>');
        });
    });

    describe('without links', function () {
        it('has no empty items', function () {
            expect(footer_spec())->not->toContain('<li></li>');
        });

        it('keeps both list labels', function () {
            expect(substr_count(footer_spec(), '<li class="oaf-footer__eyebrow">'))->toBe(2);
        });
    });

    it('links to donations', function () {
        expect(footer_spec())->toContain('href="https://donate.oaf.org.au/"');
    });

    it('lists the other services', function (string $service) {
        expect(footer_spec())->toContain($service);
    })->with(['Planning Alerts', 'Right to Know', 'They Vote for You']);

    // The governed OAF footer wording. Changing it needs CEO sign-off.
    it('has the governed wording', function (string $text) {
        expect(footer_spec())->toContain($text);
    })->with([
        'is a public digital online library and a',
        'ABN&nbsp;<a href="https://www.abr.business.gov.au/ABN/View/24138089942">24&nbsp;138&nbsp;089&nbsp;942</a>',
        'OpenAustralia Foundation acknowledges the traditional Owners of Country throughout Australia',
    ]);

    // The ACNC tick's licence requires it to link to OAF's register entry.
    it('links the ACNC tick to the register', function () {
        expect(footer_spec())->toContain('href="https://www.acnc.gov.au/charity/charities/6bf25724-39af-e811-a960-000d3ad24282/profile"');
    });

    it('shows the ACNC tick', function () {
        expect(footer_spec())->toContain('acnc-registered-charity-colour.svg');
    });

    it('links to OAF elsewhere', function (string $url) {
        expect(footer_spec())->toContain('href="' . $url . '"');
    })->with([
        'https://github.com/openaustralia',
        'https://bsky.app/profile/oaf.org.au',
        'https://social.oaf.org.au/@oaf',
        'https://www.linkedin.com/company/openaustralia-foundation',
    ]);
});
