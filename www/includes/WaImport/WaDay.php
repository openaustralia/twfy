<?php

namespace OpenAustralia\TWFY\WaImport;

/**
 * One chamber's sitting day, as the Parliament of Western Australia's sitting calendar described it in the day's saved
 * event.json.
 */
final readonly class WaDay {

    /**
     * Where the Parliament keeps its Hansard.
     */
    private const HANSARD = 'https://www.parliament.wa.gov.au/hansard/daily/';

    /**
     * Creates the day.
     *
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     * @param \OpenAustralia\TWFY\WaImport\WaChamber $chamber
     *   The chamber that sat.
     * @param string $houseCode
     *   The Parliament's code for the chamber, which its addresses use.
     * @param string|null $sourceUrl
     *   The original full-day PDF when the calendar supplied an archive day.
     */
    public function __construct(
      public string $date,
      public WaChamber $chamber,
      public string $houseCode,
      public ?string $sourceUrl = null,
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
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($event['sittingDate'] ?? ''));
        if ($date === false || $date->format('Y-m-d') !== $event['sittingDate']) {
            throw new \InvalidArgumentException("'" . ($event['sittingDate'] ?? '') . "' is not a sitting date");
        }
        $code = (string) ($event['houseCode'] ?? '');
        $url = $event['sourceUrl'] ?? null;
        if ($url !== null && !str_starts_with($url, 'https://www.parliament.wa.gov.au/')) {
            throw new \InvalidArgumentException('Invalid WA Hansard source');
        }
        return new self($date->format('Y-m-d'), WaChamber::fromHouseCode($code), $code, $url);
    }

    /**
     * The address of the day's Hansard on the Parliament's site, which the items link to.
     */
    public function url(): string {
        return $this->sourceUrl ?? self::HANSARD . $this->houseCode . '/' . $this->date;
    }

    /**
     * What to call the day: its date and chamber.
     */
    public function label(): string {
        return $this->date . ' ' . $this->chamber->title();
    }

}
