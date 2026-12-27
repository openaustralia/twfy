<?php

/**
 * @file
 * Old links to a single speech at /debate/?id=, through Laravel's routes. Uses a made-up gid.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

uses(TransactionalTestCase::class);

beforeEach(function () {
    MemberPageStubs::bind();
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /debate/', function () {
    describe('with ?id=', function () {
        it('redirects permanently', function () {
            expect(MemberPageStubs::get('/debate/?id=2036-03-04.3.3')->getStatusCode())->toBe(301);
        });

        it('sends it to the debate pages', function () {
            expect(MemberPageStubs::get('/debate/?id=2036-03-04.3.3')->headers->get('Location'))->toEndWith('/debates/?id=2036-03-04.3.3');
        });

        it('passes on only the id', function () {
            expect(MemberPageStubs::get('/debate/?id=2036-03-04.3.3&s=tax')->headers->get('Location'))->toEndWith('/debates/?id=2036-03-04.3.3');
        });
    });

    describe('as /debate/index.php', function () {
        it('redirects the same way', function () {
            expect(MemberPageStubs::get('/debate/index.php?id=2036-03-04.3.3')->headers->get('Location'))->toEndWith('/debates/?id=2036-03-04.3.3');
        });
    });

    describe('without an id', function () {
        it('answers 404', function () {
            expect(MemberPageStubs::get('/debate/')->getStatusCode())->toBe(404);
        });
    });
});
