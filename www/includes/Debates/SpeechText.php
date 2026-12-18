<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Hansard;

if (!class_exists('URL', false)) {
    include_once __DIR__ . '/../url.php';
}
include_once __DIR__ . '/../easyparliament/glossary.php';
include_once __DIR__ . '/../easyparliament/HansardSpeechView.php';

/**
 * The text of the items on a federal debate page, ready to show: with glossary links and any search words marked.
 */
final class SpeechText {

    /**
     * Each item's text as HTML, in the order the legacy debate pages built it.
     *
     * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard> $items
     *   The items, with their epobjects loaded.
     * @param string $search
     *   The words someone searched for, to mark, or ''.
     * @param bool $glossary
     *   Whether to link glossary terms.
     *
     * @return array<int, string>
     *   The HTML, by epobject_id. Its source is the loader's stored HTML, which is already escaped.
     */
    public static function for(Collection $items, string $search, bool $glossary): array {
        $speeches = $items->filter(fn (Hansard $item): bool => $item->type === HansardType::Speech);
        $bodies = $speeches->map(fn (Hansard $item): string => (string) $item->epobject?->body)->all();

        if ($bodies !== []) {
            $terms = $glossary ? new \GLOSSARY(['sort' => 'regexp_replace']) : null;
            $bodies = $terms ? $terms->glossarise($bodies, 1) : $bodies;
            if ($search !== '') {
                $bodies = (new \SEARCHENGINE($search))->highlight($bodies);
            }
            $bodies = $terms ? $terms->glossarise_titletags($bodies) : $bodies;
        }

        return $items->mapWithKeys(fn (Hansard $item, int $key): array => [
            $item->epobject_id => \HansardSpeechView::cleanBody($bodies[$key] ?? $item->epobject?->body),
        ])->all();
    }

}
