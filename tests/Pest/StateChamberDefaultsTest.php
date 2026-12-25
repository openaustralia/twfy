<?php

/**
 * @file
 * What the state chamber enums share.
 */

require_once __DIR__ . '/../bootstrap.php';

use OpenAustralia\TWFY\ActImport\ActChamber;
use OpenAustralia\TWFY\NtImport\NtChamber;
use OpenAustralia\TWFY\SaImport\SaChamber;
use OpenAustralia\TWFY\WaImport\WaChamber;

describe('title()', function () {
    it('names the chamber', function ($chamber, string $title) {
        expect($chamber->title())->toBe($title);
    })->with([
        'one house' => [ActChamber::LegislativeAssembly, 'ACT Legislative Assembly'],
        'a lower house' => [WaChamber::LegislativeAssembly, 'Western Australian Legislative Assembly'],
        'an upper house' => [WaChamber::LegislativeCouncil, 'Western Australian Legislative Council'],
        'a House of Assembly' => [SaChamber::HouseOfAssembly, 'South Australian House of Assembly'],
        'a territory' => [NtChamber::LegislativeAssembly, 'Northern Territory Legislative Assembly'],
    ]);
});

describe('slug()', function () {
    it('says assembly or council', function ($chamber, string $slug) {
        expect($chamber->slug())->toBe($slug);
    })->with([
        'one house' => [ActChamber::LegislativeAssembly, 'assembly'],
        'a House of Assembly' => [SaChamber::HouseOfAssembly, 'assembly'],
        'an upper house' => [SaChamber::LegislativeCouncil, 'council'],
    ]);
});

describe('isUpperHouse()', function () {
    it('is true for a Legislative Council', function () {
        expect(WaChamber::LegislativeCouncil->isUpperHouse())->toBeTrue();
    });

    it('is false for an assembly', function () {
        expect(ActChamber::LegislativeAssembly->isUpperHouse())->toBeFalse();
    });
});

describe('fromHouse()', function () {
    it('finds the chamber by member.house', function () {
        expect(WaChamber::fromHouse(12))->toBe(WaChamber::LegislativeCouncil);
    });

    it('is null for another house', function () {
        expect(ActChamber::fromHouse(1))->toBeNull();
    });
});

describe('major()', function () {
    it('is the enum value', function () {
        expect(SaChamber::LegislativeCouncil->major())->toBe(402);
    });
});
