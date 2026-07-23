<?php

namespace App\Console\Commands;

use App\Models\DigitalLink;
use Illuminate\Console\Command;

class ReleaseExpiredLinkReservations extends Command
{
    protected $signature = 'links:release-expired-reservations';

    protected $description = 'Libera las reservas de enlaces que superaron el tiempo límite';

    public function handle(): int
    {
        $released = DigitalLink::releaseExpiredReservations();

        $this->info("Reservas liberadas: {$released}");

        return self::SUCCESS;
    }
}
