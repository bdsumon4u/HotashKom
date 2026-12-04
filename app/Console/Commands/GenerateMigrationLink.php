<?php

namespace App\Console\Commands;

use App\Services\StoreMigrationExporter;
use Illuminate\Console\Command;

class GenerateMigrationLink extends Command
{
    protected $signature = 'hotashkom:migration-link {--hours=24 : Validity duration in hours (1 to 168)}';

    protected $description = 'Generate a temporary signed migration URL for EcomBooster SaaS Control Panel without .env tokens';

    public function handle(StoreMigrationExporter $exporter): int
    {
        $hours = max(1, min(168, (int) $this->option('hours')));
        $issued = $exporter->issueSignedMigrationUrl($hours);

        $this->info('Temporary signed migration URL (valid until '.$issued['expires_at'].'):');
        $this->newLine();
        $this->line($issued['url']);
        $this->newLine();
        $this->comment('Paste this URL into the EcomBooster SaaS Control Panel migration form.');

        return self::SUCCESS;
    }
}
