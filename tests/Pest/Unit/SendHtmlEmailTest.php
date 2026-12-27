<?php

require_once __DIR__.'/../../bootstrap.php';
require_once __DIR__.'/../../../www/includes/utility.php';

/**
 * Sends an HTML email, and gives what reaches the mail system.
 *
 * @return array{subject: string, message: string, headers: string}
 */
function send_html_email(string $subject = 'Hello', string $text = 'Kia ora', string $html = '<p>Kia ora</p>'): array
{
    $sent = [];
    set_mail_transport(function (string $to, string $subject, string $message, string $headers) use (&$sent): bool {
        $sent = compact('subject', 'message', 'headers');

        return true;
    });
    send_email('alice@example.invalid', $subject, $text, html: $html);

    return $sent;
}

/**
 * The versions of an email in the order they were sent, decoded and keyed by content type.
 *
 * @param  array{subject: string, message: string, headers: string}  $sent
 * @return array<string, string>
 */
function html_email_versions(array $sent): array
{
    preg_match('/boundary="?([^"\s]+)/', $sent['headers'], $boundary);
    $versions = [];
    foreach (array_slice(explode('--'.$boundary[1], $sent['message']), 1, -1) as $part) {
        [$headers, $body] = explode("\n\n", trim($part), 2);
        preg_match('#Content-Type: ([^;]+; charset=[\w-]+)#', $headers, $type);
        $versions[$type[1]] = quoted_printable_decode($body);
    }

    return $versions;
}

beforeEach(function () {
    if (! defined('CONTACTEMAIL')) {
        define('CONTACTEMAIL', 'contact@example.invalid');
    }
});

afterEach(function () {
    set_mail_transport(null);
});

describe('send_email() with HTML', function () {
    it('sends the text, then the HTML', function () {
        expect(html_email_versions(send_html_email()))->toBe([
            'text/plain; charset=utf-8' => 'Kia ora',
            'text/html; charset=utf-8' => '<p>Kia ora</p>',
        ]);
    });

    it('keeps symbols in both versions', function () {
        $versions = html_email_versions(send_html_email(text: 'Renée’s $18.7 million…', html: '<p>Renée’s $18.7 million…</p>'));

        expect(array_values($versions))->toBe(['Renée’s $18.7 million…', '<p>Renée’s $18.7 million…</p>']);
    });

    it('declares its content type once', function () {
        expect(substr_count(send_html_email()['headers'], 'Content-Type:'))->toBe(1);
    });

    it('says it has two versions', function () {
        expect(send_html_email()['headers'])->toContain("MIME-Version: 1.0\nContent-Type: multipart/alternative; boundary=");
    });

    it('keeps lines within the email limit', function () {
        $longest = max(array_map(strlen(...), explode("\n", send_html_email(html: '<p>'.str_repeat('word ', 1000).'</p>')['message'])));

        expect($longest)->toBeLessThanOrEqual(76);
    });

    it('leaves a plain subject as it is', function () {
        expect(send_html_email('New in Parliament: Alex Example')['subject'])->toBe('New in Parliament: Alex Example');
    });

    it('sends a subject with accents as ASCII', function () {
        expect(send_html_email('New in Parliament: Renée Exampleton')['subject'])->toMatch('/^[\x20-\x7e\r\n]+$/');
    });

    it('keeps the accents in a subject', function () {
        expect(iconv_mime_decode(send_html_email('New in Parliament: Renée Exampleton')['subject'], 0, 'UTF-8'))->toBe('New in Parliament: Renée Exampleton');
    });

    it('starts no new header from a subject', function (string $break) {
        expect(send_html_email("climate{$break}Bcc: bob@example.invalid")['subject'])->not->toMatch('/\n(?![ \t])|\r(?!\n)/');
    })->with(["\n", "\r\n", "\r", "\r\n\r\n"]);
});
