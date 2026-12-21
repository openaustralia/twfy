<?php

namespace OpenAustralia\TWFY\Admin;

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Member;

/**
 * Which sitting Representatives have a large photo, only a small one, or none.
 */
class PhotoStatusController extends AdminController {

    /**
     * @param \Closure(int): ?string|null $photoSize
     *   Gives a person's photo size, 'L' or 'S', or null for none. Defaults to find_rep_image().
     */
    public function __construct(private ?\Closure $photoSize = null) {
    }

    /**
     * Lists the sitting Representatives by the photos they have.
     */
    public function index(): void {
        $this->page('admin_photo_status', function () {
            $photoSize = $this->photoSize ?? function (int $person_id): ?string {
                include_once __DIR__ . '/../easyparliament/member.php';
                return find_rep_image($person_id)[1];
            };

            $groups = ['none' => [], 'small' => [], 'both' => []];
            $members = Member::inHouse(House::Representatives)
              ->sitting()
              ->orderBy('last_name')
              ->orderBy('first_name')
              ->get(['person_id', 'first_name', 'last_name', 'constituency', 'party']);
            foreach ($members as $member) {
                $group = match ($photoSize((int) $member->person_id)) {
                    'L' => 'both',
                    'S' => 'small',
                    default => 'none',
                };
                $groups[$group][] = [
                    'name' => $member->first_name . ' ' . $member->last_name,
                    'party' => $member->party,
                    'electorate' => $member->constituency,
                ];
            }

            return $this->view('admin.photo_status', ['groups' => $groups]);
        });
    }

}
