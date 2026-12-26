<?php

/**
 * @file
 * Specs for find_profile_image().
 */

const PROFILE_IMAGE_PID = 99999990;

function profile_image_fixture(string $size, string $ext = 'jpg'): void {
    $dir = FILEIMAGEPATH . $size;
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    file_put_contents($dir . '/' . PROFILE_IMAGE_PID . '.' . $ext, 'not a real photo');
}

describe('find_profile_image()', function () {
    afterEach(function () {
        foreach (['mps', 'mpsL', 'mpsXL'] as $size) {
            foreach (glob(FILEIMAGEPATH . $size . '/' . PROFILE_IMAGE_PID . '.*') as $file) {
                unlink($file);
            }
        }
    });

    describe('with an XL photo', function () {
        beforeEach(function () {
            profile_image_fixture('mpsXL');
            profile_image_fixture('mpsL');
        });

        it('gives the XL photo', function () {
            expect(find_profile_image(PROFILE_IMAGE_PID))->toBe([IMAGEPATH . 'mpsXL/' . PROFILE_IMAGE_PID . '.jpg', 'XL']);
        });
    });

    describe('with an XL png', function () {
        beforeEach(fn () => profile_image_fixture('mpsXL', 'png'));

        it('gives the png', function () {
            expect(find_profile_image(PROFILE_IMAGE_PID))->toBe([IMAGEPATH . 'mpsXL/' . PROFILE_IMAGE_PID . '.png', 'XL']);
        });
    });

    describe('without an XL photo', function () {
        beforeEach(fn () => profile_image_fixture('mpsL'));

        it('falls back to the L photo', function () {
            expect(find_profile_image(PROFILE_IMAGE_PID))->toBe([IMAGEPATH . 'mpsL/' . PROFILE_IMAGE_PID . '.jpg', 'L']);
        });
    });

    describe('without any photo', function () {
        it('gives two nulls', function () {
            expect(find_profile_image(PROFILE_IMAGE_PID))->toBe([null, null]);
        });
    });
});
