<?php

/**
 * @file
 * The news choice shared by the join and edit forms.
 */

require_once __DIR__.'/../../../bootstrap.php';

use Illuminate\Support\ViewErrorBag;

describe('the news field', function () {
    it('has the id the error summary links to', function () {
        twfy_laravel();
        expect(view('components.account.news', ['errors' => new ViewErrorBag])->render())->toContain('id="news"');
    });
});
