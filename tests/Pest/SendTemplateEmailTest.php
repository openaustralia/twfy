<?php

/**
 * @file
 * What send_template_email() puts in an email's text.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/includes/utility.php';

beforeEach(function () {
    if (!defined('CONTACTEMAIL')) {
        define('CONTACTEMAIL', 'contact@example.invalid');
    }
    set_mail_transport(function (string $to, string $subject, string $message): bool {
        $this->message = $message;
        return true;
    });
    $this->sendAlert = function (string $data): string {
        send_template_email(['to' => 'alice@example.invalid', 'template' => 'alert_mailout'], ['DATA' => $data]);
        return $this->message;
    };
});

afterEach(function () {
    set_mail_transport(null);
});

describe('send_template_email()', function () {
    it('keeps text a regex would replace', function (string $text) {
        expect(($this->sendAlert)($text))->toContain($text);
    })->with([
        'dollar amount' => ['an additional $18.7 million into the $16.8 million package'],
        'backslash and digit' => ['schedule \1 of the bill'],
    ]);
});
