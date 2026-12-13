<?php

namespace OpenAustralia\TWFY\SaImport;

/**
 * One chamber's sitting day, as the Parliament of South Australia's Hansard API described it in the day's saved
 * event.json.
 */
final readonly class SaDay {

    /**
     * Creates the day.
     *
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     * @param \OpenAustralia\TWFY\SaImport\SaChamber $chamber
     *   The chamber that sat.
     * @param string $pdf
     *   The address of the day's PDF, which the items link to.
     */
    public function __construct(
      public string $date,
      public SaChamber $chamber,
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
     *   When the chamber or the date is not what was expected.
     */
    public static function fromDirectory(string $directory): self {
        $event = json_decode((string) file_get_contents($directory . '/event.json'), true, 512, JSON_THROW_ON_ERROR);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($event['date'] ?? ''));
        if ($date === false) {
            throw new \InvalidArgumentException("'" . ($event['date'] ?? '') . "' is not a sitting date");
        }
        return new self($date->format('Y-m-d'), SaChamber::fromHouseCode((string) ($event['houseCode'] ?? '')), (string) ($event['pdfUrl'] ?? ''));
    }

    /**
     * What to call the day: its date and chamber.
     */
    public function label(): string {
        return $this->date . ' ' . $this->chamber->title();
    }

}
