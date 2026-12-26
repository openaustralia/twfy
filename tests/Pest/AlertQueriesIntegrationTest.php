<?php

/**
 * @file
 */

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../../www/includes/utility.php';
require_once __DIR__.'/Support/AlertFixtures.php';

use OpenAustralia\TWFY\Models\Alert as AlertModel;

uses(TransactionalTestCase::class);

/**
 * The addresses in a fetch() result that belong to these specs.
 *
 * @param  array<string, mixed>  $result
 *                                        What ALERT::fetch() returned.
 * @return list<string>
 *                      The fictional addresses, in the order returned.
 */
function fetched_emails(array $result): array
{
    $emails = array_column($result['data'], 'email');

    return array_values(array_filter($emails, fn ($email) => str_ends_with($email, '@example.invalid')));
}

describe('ALERT::fetch()', function () {
    beforeEach(function () {
        AlertFixtures::alert('b-live@example.invalid', 'speaker:10001');
        AlertFixtures::alert('a-live@example.invalid', 'speaker:10001');
        AlertFixtures::alert('gone@example.invalid', 'speaker:10001', true, true);
        AlertFixtures::alert('new@example.invalid', 'speaker:10001', false);
    });

    describe('with confirmed and not deleted', function () {
        it('returns the live alerts by email', function () {
            expect(fetched_emails((new ALERT)->fetch(1, 0)))->toBe(['a-live@example.invalid', 'b-live@example.invalid']);
        });

        it('labels the result', function () {
            expect((new ALERT)->fetch(1, 0)['info'])->toBe('Alert');
        });

        it('returns each alert with the columns the mailer reads', function () {
            $row = (new ALERT)->fetch(1, 0)['data'][0];

            expect(array_keys($row))->toEqualCanonicalizing(['alert_id', 'email', 'criteria', 'registrationtoken', 'deleted', 'confirmed']);
        });
    });

    describe('with deleted alerts', function () {
        it('returns the deleted alerts', function () {
            expect(fetched_emails((new ALERT)->fetch(1, 1)))->toBe(['gone@example.invalid']);
        });
    });

    describe('with unconfirmed alerts', function () {
        it('returns the unconfirmed alerts', function () {
            expect(fetched_emails((new ALERT)->fetch(0, 0)))->toBe(['new@example.invalid']);
        });
    });

    describe('with SQL in an argument', function () {
        it('treats it as a value', function () {
            expect(fetched_emails((new ALERT)->fetch('1 OR 1=1', 0)))->toBe(['a-live@example.invalid', 'b-live@example.invalid']);
        });

        it('leaves the table alone', function () {
            (new ALERT)->fetch('1; DROP TABLE alerts', 0);

            expect(AlertModel::count())->toBeGreaterThanOrEqual(4);
        });
    });
});

describe('ALERT::listalerts()', function () {
    it('lists without error', function () {
        expect((new ALERT)->listalerts())->toBeNull();
    });
});

describe('ALERT::email_exists()', function () {
    beforeEach(function () {
        AlertFixtures::alert('alice@example.invalid', 'speaker:10001');
    });

    it('finds an address with an alert', function () {
        expect((new ALERT)->email_exists('alice@example.invalid'))->toBeTrue();
    });

    it('does not find an unknown address', function () {
        expect((new ALERT)->email_exists('nobody@example.invalid'))->toBeFalse();
    });

    it('does not find an empty address', function () {
        expect((new ALERT)->email_exists(''))->toBeFalse();
    });
});
