<?php

namespace OpenAustralia\TWFY\NswImport;

use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads one NSW sitting day for one chamber, from the folder fetch-nsw.rb saved, into the hansard and epobject tables.
 *
 * Gids are the chamber's prefix, the date, the topic's place in the day and the item's place in the topic, so loading
 * a day again updates the rows it made before.
 */
class NswDayLoader {

    /**
     * Creates the loader.
     *
     * @param \OpenAustralia\TWFY\XmlImport\HansardRowWriter $writer
     *   Saves each item.
     * @param \OpenAustralia\TWFY\NswImport\NswMembers $members
     *   Makes member rows for speakers.
     * @param \OpenAustralia\TWFY\NswImport\NswFragmentParser $parser
     *   Reads the fragments.
     */
    public function __construct(
      private readonly HansardRowWriter $writer,
      private readonly NswMembers $members,
      private readonly NswFragmentParser $parser = new NswFragmentParser(),
    ) {
    }

    /**
     * The date and chamber of a saved day.
     *
     * @return array{date: string, chamber: \OpenAustralia\TWFY\NswImport\NswChamber, draft: bool, pdf: string}
     *   The listing entry's details.
     */
    public function describe(string $directory): array {
        $event = json_decode((string) file_get_contents($directory . '/event.json'), true, 512, JSON_THROW_ON_ERROR);
        return [
            'date' => $event['date'],
            'chamber' => NswChamber::fromName($event['Chamber']),
            'draft' => (bool) $event['Uncorrected'],
            'pdf' => (string) $event['PdfDocId'],
        ];
    }

    /**
     * Loads a day.
     *
     * @param string $directory
     *   The day's folder, holding event.json, toc.xml and fragments/.
     *
     * @return array{items: int, members: int, missing: int, extra: list<string>}
     *   How many items and members were written, how many fragments the table of contents lists that were not
     *   saved, and the gids already stored for the day that this load did not write.
     */
    public function load(string $directory): array {
        $day = $this->describe($directory);
        $chamber = $day['chamber'];
        $date = $day['date'];
        $source = 'https://api.parliament.nsw.gov.au/api/hansard/search/daily/pdf/' . $day['pdf'];

        $parsed = [];
        $missing = 0;
        $speakers = [];
        foreach ($this->topics($directory . '/toc.xml') as $topic) {
            $path = $directory . '/fragments/' . $topic['uid'] . '.xml';
            if (!is_file($path)) {
                $missing++;
                continue;
            }
            $fragment = $this->parser->parse((string) file_get_contents($path));
            $fragment['proceeding'] = $fragment['proceeding'] !== '' ? $fragment['proceeding'] : $topic['proceeding'];
            $parsed[] = $fragment;
            foreach ($fragment['speakers'] as $id => $speaker) {
                $speakers[$id]['names'] = array_merge($speakers[$id]['names'] ?? [], $speaker['names']);
                $speakers[$id]['electorate'] = ($speakers[$id]['electorate'] ?? '') ?: $speaker['electorate'];
            }
        }

        $memberIds = [];
        foreach ($speakers as $nswId => $speaker) {
            $memberIds[$nswId] = $this->members->ensure($nswId, $speaker['names'], $speaker['electorate'], $chamber, $date);
        }

        $written = [];
        $hpos = 0;
        $section = 0;
        $subsection = 0;
        $lastProceeding = null;
        $proof = $day['draft'] ? 1 : 0;
        foreach ($parsed as $index => $fragment) {
            $position = 0;
            $save = function (string $html, int $type, int $speaker, ?string $time) use (&$written, &$hpos, &$position, $index, $chamber, $date, $source, $proof, &$section, &$subsection): int {
                $position++;
                $hpos++;
                $gid = $chamber->gidPrefix() . $date . '.' . ($index + 1) . '.' . $position;
                $written[] = $gid;
                return $this->writer->save($html, [
                    $gid, $type, $speaker, $chamber->value, 0, $type === 10 ? 0 : $section, $type === 10 || $type === 11 ? 0 : $subsection,
                    $hpos, $date, $time, $source, $proof,
                ]);
            };

            if ($fragment['proceeding'] !== $lastProceeding) {
                $lastProceeding = $fragment['proceeding'];
                $section = $subsection = $save(htmlspecialchars($lastProceeding !== '' ? $lastProceeding : 'Proceedings', ENT_NOQUOTES | ENT_SUBSTITUTE), 10, 0, null);
            }
            foreach ($fragment['items'] as $item) {
                if ($item['kind'] === 'minor') {
                    if ($item['html'] !== '') {
                        $subsection = $save($item['html'], 11, 0, null);
                    }
                    continue;
                }
                if ($item['kind'] === 'procedural') {
                    $save($item['html'], 13, 0, null);
                    continue;
                }
                $speaker = $item['speaker'] === null ? 0 : $memberIds[$item['speaker']];
                $html = $speaker === 0 ? '<p class="unknownspeaker">' . htmlspecialchars($item['speakername'], ENT_NOQUOTES | ENT_SUBSTITUTE) . ':</p> ' . $item['html'] : $item['html'];
                $save($html, 12, $speaker, $item['time']);
            }
        }

        $stored = Hansard::query()->toBase()->where('hdate', $date)->where('major', $chamber->value)->pluck('gid')->all();
        return ['items' => count($written), 'members' => count($memberIds), 'missing' => $missing, 'extra' => array_values(array_diff($stored, $written))];
    }

    /**
     * The topics in a day's table of contents, in order, with the proceeding each belongs to.
     *
     * @return list<array{uid: string, proceeding: string}>
     *   The topics.
     */
    private function topics(string $path): array {
        $document = new \DOMDocument();
        if (!@$document->load($path, LIBXML_NONET)) {
            throw new \RuntimeException("Could not parse $path");
        }
        $xpath = new \DOMXPath($document);
        $topics = [];
        foreach ($xpath->query('//proceeding') as $proceeding) {
            $name = trim((string) $xpath->evaluate('string(proceedinginfo/text)', $proceeding));
            foreach ($xpath->query('topic[@uid]', $proceeding) as $topic) {
                $topics[] = ['uid' => $topic->getAttribute('uid'), 'proceeding' => $name];
            }
        }
        return $topics;
    }

}
