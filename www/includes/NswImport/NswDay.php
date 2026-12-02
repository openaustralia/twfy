<?php

namespace OpenAustralia\TWFY\NswImport;

/**
 * One chamber's sitting day, as the NSW API's listing described it in the day's saved event.json.
 */
final readonly class NswDay {

    /**
     * Creates the day.
     *
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     * @param \OpenAustralia\TWFY\NswImport\NswChamber $chamber
     *   The chamber that sat.
     * @param bool $draft
     *   Whether the transcript is still uncorrected.
     * @param string $pdf
     *   The id of the day's PDF, which the items link to.
     */
    public function __construct(
      public string $date,
      public NswChamber $chamber,
      public bool $draft,
      public string $pdf,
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
     *   When the chamber is not one we know.
     */
    public static function fromDirectory(string $directory): self {
        $event = json_decode((string) file_get_contents($directory . '/event.json'), true, 512, JSON_THROW_ON_ERROR);
        return new self($event['date'], NswChamber::fromName($event['Chamber']), (bool) $event['Uncorrected'], (string) $event['PdfDocId']);
    }

    /**
     * What to call the day: its date and chamber.
     */
    public function label(): string {
        return $this->date . ' ' . $this->chamber->title();
    }

}
