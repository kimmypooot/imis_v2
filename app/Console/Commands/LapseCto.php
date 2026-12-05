<?php

namespace App\Console\Commands;

use App\Support\HR\Leave\CtoCertificates;
use Illuminate\Console\Command;

class LapseCto extends Command
{
    protected $signature = 'imis:lapse-cto';

    protected $description = 'Lapse the unused Compensatory Time Off credits of certificates that have expired';

    public function handle(CtoCertificates $certificates): int
    {
        $result = $certificates->lapseExpired();
        $this->info("{$result['certificates']} certificate(s) lapsed, {$result['days']} day(s) taken off.");

        return self::SUCCESS;
    }
}
