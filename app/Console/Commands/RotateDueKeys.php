<?php

namespace App\Console\Commands;

use App\Support\KeyRotation;
use Illuminate\Console\Command;

class RotateDueKeys extends Command
{
    protected $signature = 'keys:rotate-due';

    protected $description = 'Erneuert OIDC-Schlüssel und SAML-Zertifikate, die bald ablaufen (wenn die automatische Erneuerung an ist)';

    public function handle(): int
    {
        $done = KeyRotation::runDue();

        if ($done === []) {
            $this->info('Nichts fällig.');

            return self::SUCCESS;
        }

        foreach ($done as $type) {
            $this->info($type === 'oidc' ? 'OIDC-Schlüssel erneuert.' : 'SAML-Zertifikat erneuert.');
        }

        return self::SUCCESS;
    }
}
