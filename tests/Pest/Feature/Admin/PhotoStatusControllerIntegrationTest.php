<?php

/**
 * @file
 * The admin photo status page, from the controller to the HTML.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AdminControllerTestCase.php';

use OpenAustralia\TWFY\Admin\PhotoStatusController;
use OpenAustralia\TWFY\Models\Member;

uses(AdminControllerTestCase::class);

describe('PhotoStatusController::index()', function () {
    beforeEach(function () {
        $sitting = ['house' => 1, 'title' => '', 'entered_house' => '2034-01-01', 'left_house' => Member::NO_END_DATE];
        Member::create($sitting + ['member_id' => 990001, 'person_id' => 990101, 'first_name' => 'Ada', 'last_name' => 'Example', 'constituency' => 'Northpoint', 'party' => 'Sample Party']);
        Member::create($sitting + ['member_id' => 990002, 'person_id' => 990102, 'first_name' => 'Bea', 'last_name' => 'Sampl&eacute;', 'constituency' => 'Southpoint', 'party' => 'Sample Party']);
        Member::create($sitting + ['member_id' => 990003, 'person_id' => 990103, 'first_name' => '<script>alert(1)</script>', 'last_name' => 'Placeholder', 'constituency' => 'Eastpoint', 'party' => 'Sample Party']);
        Member::create(['member_id' => 990004, 'person_id' => 990104, 'house' => 2, 'title' => '', 'first_name' => 'Cy', 'last_name' => 'Senator', 'constituency' => 'Westland', 'party' => 'Sample Party', 'entered_house' => '2034-01-01', 'left_house' => Member::NO_END_DATE]);
        $sizes = [990101 => 'L', 990102 => 'S'];
        $this->html = $this->render(fn () => (new PhotoStatusController(fn (int $id): ?string => $sizes[$id] ?? null))->index());
    });

    it('draws the page around the lists', function () {
        expect($this->html)->toStartWith('[page_start]');
    });

    it('lists a member with no photo', function () {
        expect($this->html)->toMatch('/No photo.*Placeholder.*Only a small photo/s');
    });

    it('lists a member with only a small photo', function () {
        expect($this->html)->toMatch('/Only a small photo.*Bea Samplé.*Large and small photos/s');
    });

    it('lists a member with both photos', function () {
        expect($this->html)->toMatch('/Large and small photos.*Ada Example/s');
    });

    it('leaves out Senators', function () {
        expect($this->html)->not->toContain('Cy Senator');
    });

    it('shows a stored entity as its character', function () {
        expect($this->html)->not->toContain('&amp;eacute;');
    });

    it('escapes a name', function () {
        expect($this->html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt; Placeholder');
    });

    it('sets the page key for the menu', function () {
        expect($GLOBALS['this_page'])->toBe('admin_photo_status');
    });
});
