<?php

namespace OpenAustralia\TWFY\Bills;

use Illuminate\Support\Str;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Bills;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\XmlImport\XmlText;

/**
 * Saves the bills named in a day of federal Hansard XML, and links them to the day's debate headings.
 *
 * The parser writes a <bills> element after the heading of each debate on a bill. Divisions carry one too, but only
 * repeat bills that their heading names. The day's Hansard has to be loaded first, as headings are matched by gid.
 */
class BillsLoader
{
    /**
     * Loads a day, replacing the links it had.
     *
     * @param  House  $house  The house that sat.
     * @param  string  $date  The day, as YYYY-MM-DD.
     * @param  list<string>  $files  The day's XML files.
     * @return array{bills: int, links: int, missing: int}
     *                                                     How many bills the day names, how many links were made, and how many headings are not in the database.
     */
    public function load(House $house, string $date, array $files): array
    {
        $bills = [];
        $links = [];
        foreach ($files as $file) {
            foreach ($this->read($file) as [$gid, $id, $title, $url]) {
                $bills[$id] = ['title' => $title, 'url' => $url];
                $links[$gid][$id] = true;
            }
        }

        return Hansard::query()->getConnection()->transaction(function () use ($house, $date, $bills, $links): array {
            $day = Hansard::onDay($house->debatesMajor(), $date);
            $billIds = $this->save($bills, $date);
            $headings = (clone $day)->whereIn('gid', array_keys($links))->pluck('epobject_id', 'gid');

            $rows = [];
            foreach ($headings as $gid => $epobjectId) {
                foreach (array_keys($links[$gid]) as $id) {
                    $rows[] = ['bill_id' => $billIds[$id], 'epobject_id' => $epobjectId];
                }
            }
            $table = Hansard::query()->getConnection()->table('bill_debates');
            (clone $table)->whereIn('epobject_id', (clone $day)->select('epobject_id'))->delete();
            (clone $table)->insert($rows);

            return ['bills' => count($bills), 'links' => count($rows), 'missing' => count($links) - $headings->count()];
        });
    }

    /**
     * Adds the bills that are new, and brings the title and address of the others up to date.
     *
     * A bill's title can change, as when a 2006 bill is next debated in 2007, so a day only changes a bill that no later
     * day names.
     *
     * @param  array<string, array{title: string, url: string}>  $bills  The bills, by source_id.
     * @return array<string, int> Their ids, by source_id.
     */
    private function save(array $bills, string $date): array
    {
        $stored = Bills::query()
            ->where('parliament', Bills::FEDERAL)
            ->whereIn('source_id', array_map('strval', array_keys($bills)))
            ->withMax('debates', 'hdate')
            ->get()
            ->keyBy('source_id');

        $ids = [];
        foreach ($bills as $id => $values) {
            $bill = $stored[$id] ?? new Bills(['parliament' => Bills::FEDERAL, 'source_id' => $id]);
            if ($bill->debates_max_hdate === null || $bill->debates_max_hdate <= $date) {
                $bill->fill($values)->save();
            }
            $ids[$id] = $bill->id;
        }

        return $ids;
    }

    /**
     * The bills a file names, each with the gid of the heading it is under.
     *
     * @return list<array{string, string, string, string}> The gid, the bill's ID, its title and its address.
     */
    private function read(string $file): array
    {
        $document = new \DOMDocument;
        if (! @$document->load($file, LIBXML_NONET)) {
            throw new \RuntimeException("Could not parse $file");
        }
        // The parser's other folders hold files with the same names. Reading one would find no bills and drop the links.
        if ($document->documentElement->nodeName !== 'debates') {
            throw new \RuntimeException("$file is not scrapedxml");
        }

        $found = [];
        $gid = null;
        foreach ($document->documentElement->childNodes as $element) {
            if (in_array($element->nodeName, ['major-heading', 'minor-heading'], true)) {
                $gid = $element->getAttribute('id');
            } elseif ($element->nodeName === 'bills' && $gid !== null) {
                foreach ($element->getElementsByTagName('bill') as $bill) {
                    $id = Str::lower(trim($bill->getAttribute('id')));
                    $title = trim($bill->textContent);
                    if ($id !== '' && $title !== '') {
                        $found[] = [$gid, $id, XmlText::fixCase($title), $bill->getAttribute('url')];
                    }
                }
            }
        }

        return $found;
    }
}
