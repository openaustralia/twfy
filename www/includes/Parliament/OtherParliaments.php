<?php

namespace OpenAustralia\TWFY\Parliament;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;

/**
 * Links from a profile to the same person's profile in every other parliament they have sat in.
 */
final class OtherParliaments {

    /**
     * The links to their other profiles.
     *
     * @param \OpenAustralia\TWFY\Parliament\Person $viewed
     *   The person as the page shows them, in one parliament.
     * @param \OpenAustralia\TWFY\Enums\State|null $state
     *   The parliament the page is about: a state, or null for the Australian Parliament.
     *
     * @return list<array{url: string, text: string, source: string|null}>
     *   The Australian Parliament first, then states in the order of their list. A state's profile is left out
     *   while the State parliaments feature is off for the visitor, as its pages answer 404.
     */
    public static function for(Person $viewed, ?State $state): array {
        $whole = Person::find($viewed->id);
        if ($whole === null) {
            return [];
        }

        $name = $viewed->latest()->full_name;
        $links = [];
        foreach ([null, ...State::cases()] as $each) {
            $own = $each === $state ? null : $whole->inParliament($each);
            if ($own === null || ($each !== null && !UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS))) {
                continue;
            }
            $links[] = [
                'url' => $own->latest()->profile_url,
                'text' => $name . ' in the ' . ($each === null ? 'Australian' : $each->title()) . ' Parliament',
                'source' => null,
            ];
        }

        return $links;
    }

}
