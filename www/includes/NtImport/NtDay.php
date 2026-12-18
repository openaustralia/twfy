<?php

namespace OpenAustralia\TWFY\NtImport;

/**
 * A Northern Territory Legislative Assembly sitting day, as the parser's parse-nt.rb described it in event.json.
 */
final readonly class NtDay {

    /**
     * Creates the day.
     *
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     * @param bool $draft
     *   Whether the Hansard is the draft, not yet the final "Debates and Questions".
     * @param string $pdf
     *   The address of the day's PDF, which the items link to.
     */
    public function __construct(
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
     *
     * @throws \JsonException
     *   When event.json is not JSON.
     * @throws \InvalidArgumentException
     *   When the date is not a date.
     */
    public static function fromDirectory(string $directory): self {
        $event = json_decode((string) file_get_contents($directory . '/event.json'), true, 512, JSON_THROW_ON_ERROR);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($event['date'] ?? ''));
        if ($date === false) {
            throw new \InvalidArgumentException("'" . ($event['date'] ?? '') . "' is not a sitting date");
        }
        return new self($date->format('Y-m-d'), (bool) ($event['draft'] ?? false), (string) ($event['pdf'] ?? ''));
    }

    /**
     * What to call the day: its date and chamber.
     */
    public function label(): string {
        return $this->date . ' ' . NtChamber::LegislativeAssembly->title();
    }

}
