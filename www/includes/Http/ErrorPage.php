<?php

namespace OpenAustralia\TWFY\Http;

/**
 * An error page for Laravel's routes to return, drawn between the legacy header and footer.
 */
class ErrorPage {

    /**
     * The page for an HTTP status.
     */
    public function render(int $status): string {
        $message = match ($status) {
            404 => ['title' => 'Page not found', 'text' => "Sorry, we couldn't find that page."],
            419 => ['title' => 'This page has expired', 'text' => 'Please go back, reload the page and try again.'],
            default => ['title' => 'Sorry, something went wrong', 'text' => 'Please try again in a moment.'],
        };

        return view('errors.page', $message + [
            'page' => 'home',
            // The menu's sign-in links bring people back to the page they left, and this one doesn't exist.
            'metadata' => ['title' => e($message['title']), 'no_return' => $status === 404],
            'notFound' => $status === 404,
        ])->render();
    }

}
