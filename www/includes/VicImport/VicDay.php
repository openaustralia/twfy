<?php

namespace OpenAustralia\TWFY\VicImport;

/**
 * One chamber's sitting day, as the Parliament of Victoria's Hansard listing described it in the day's saved event.json.
 */
final readonly class VicDay {

    private const SITE = 'https://www.parliament.vic.gov.au';

    /**
     * Creates the day.
     *
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     * @param \OpenAustralia\TWFY\VicImport\VicChamber $chamber
     *   The chamber that sat.
     * @param bool $draft
     *   Whether the listing says the transcript is not final yet.
     * @param string $pdf
     *   The address of the day's PDF, which the items link to.
     * @param string $firstPage
     *   The id of the day's first page, such as HANSARD-2145855009-37509.
     */
    public function __construct(
      public string $date,
      public VicChamber $chamber,
      public bool $draft,
      public string $pdf,
      public string $firstPage,
    ) {
    }

    /**
     * Reads a saved day's event.json.
     *
     * @param string $directory
     *   The day's folder.
     *
     * @throws \JsonException
     *   When event.json is not JSON.
     * @throws \InvalidArgumentException
     *   When the chamber, the date or the first page is not what was expected.
     */
    public static function fromDirectory(string $directory): self {
        $event = json_decode((string) file_get_contents($directory . '/event.json'), true, 512, JSON_THROW_ON_ERROR);
        $date = \DateTimeImmutable::createFromFormat('!j F Y', (string) ($event['title'] ?? ''));
        if ($date === false) {
            throw new \InvalidArgumentException("'{$event['title']}' is not a sitting date");
        }
        if (!preg_match('{/hansard-details/(HANSARD-[0-9-]+)}', (string) ($event['onlineButton']['href'] ?? ''), $first)) {
            throw new \InvalidArgumentException('The day has no page to read online');
        }
        $pdf = (string) ($event['downloadButton']['href'] ?? '');
        return new self(
          $date->format('Y-m-d'),
          VicChamber::fromListingHouse((int) $event['house']),
          ($event['status'] ?? '') !== 'Final',
          $pdf === '' ? '' : self::SITE . $pdf,
          $first[1],
        );
    }

    /**
     * What to call the day: its date and chamber.
     */
    public function label(): string {
        return $this->date . ' ' . $this->chamber->title();
    }

}
