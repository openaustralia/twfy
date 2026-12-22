<?php

/**
 * @file
 */

defined('WEBPATH') || define('WEBPATH', '/');

describe('alert_details_to_criteria()', function () {
    it('joins what was given', function (string $keyword, string $pid, string $expected) {
        expect(alert_details_to_criteria(['keyword' => $keyword, 'pid' => $pid]))->toBe($expected);
    })->with([
        'a keyword alone' => ['climate change', '', 'climate change'],
        'a numeric keyword' => ['2024', '', '2024'],
        'a keyword with an apostrophe' => ["children's education", '', "children's education"],
        'a keyword with spaces around it' => ['  budget  ', '', '  budget  '],
        'a speaker alone' => ['', '12345', 'speaker:12345'],
        'a keyword then a speaker' => ['budget', '54321', 'budget speaker:54321'],
        'a phrase then a speaker' => ['renewable energy', '11111', 'renewable energy speaker:11111'],
        'nothing' => ['', '', ''],
    ]);
});

describe('new ALERT()', function () {
    it('starts with an empty property', function (string $property) {
        expect((new ALERT())->$property)->toBe('');
    })->with(['alert_id', 'email', 'criteria']);
});
