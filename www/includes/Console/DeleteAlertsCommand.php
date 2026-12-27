<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Models\Alert;
use Symfony\Component\Console\Input\StreamableInputInterface;

/**
 * Stops every email alert for the addresses on standard input, for staff. Each alert counts as cancelled for the day.
 */
class DeleteAlertsCommand extends Command
{
    protected $signature = 'alerts:delete';

    protected $description = 'Stops all email alerts for each address on standard input, one per line';

    /**
     * Stops each address's alerts, printing how many there were.
     */
    public function handle(): int
    {
        $stream = ($this->input instanceof StreamableInputInterface ? $this->input->getStream() : null) ?? STDIN;
        while (($line = fgets($stream)) !== false) {
            $email = trim($line);
            if ($email === '') {
                continue;
            }
            $this->components->twoColumnDetail($email, Alert::stopAllAt($email).' stopped');
        }

        return self::SUCCESS;
    }
}
