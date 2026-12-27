<?php

namespace OpenAustralia\TWFY\States;

use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * A sitting day the parser read from a Hansard PDF, such as fetch-act.rb's, as it described it in event.json.
 */
final readonly class PdfDay {

    /**
     * Creates the day.
     *
     * @param \OpenAustralia\TWFY\Parliament\StateChamber $chamber
     *   The chamber that sat.
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     * @param bool $draft
     *   Whether the Hansard is a draft or proof, not yet the final one.
     * @param string $pdf
     *   The address of the day's PDF, which the items link to.
     */
    public function __construct(
      public StateChamber $chamber,
      public string $date,
      public bool $draft,
      public string $pdf,
    ) {
    }

    /**
     * Reads a saved day's event.json.
     *
     * @param string $directory
     *   The day's folder.
     * @param \OpenAustralia\TWFY\Parliament\StateChamber $chamber
     *   The chamber that sat.
     *
     * @throws \JsonException
     *   When event.json is not JSON.
     * @throws \InvalidArgumentException
     *   When the sitting date or proof flag is invalid.
     */
    public static function fromDirectory(string $directory, StateChamber $chamber): self {
        $event = json_decode((string) file_get_contents($directory . '/event.json'), true, 512, JSON_THROW_ON_ERROR);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($event['date'] ?? ''));
        if ($date === false || $date->format('Y-m-d') !== $event['date']) {
            throw new \InvalidArgumentException("'" . ($event['date'] ?? '') . "' is not a sitting date");
        }
        if (!is_bool($event['draft'] ?? null)) {
            throw new \InvalidArgumentException('event.json must give draft as true or false');
        }
        return new self($chamber, $date->format('Y-m-d'), $event['draft'], (string) ($event['pdf'] ?? ''));
    }

    /**
     * What to call the day: its date and chamber.
     */
    public function label(): string {
        return $this->date . ' ' . $this->chamber->title();
    }

}
