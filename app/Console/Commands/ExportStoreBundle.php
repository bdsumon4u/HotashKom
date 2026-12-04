<?php

namespace App\Console\Commands;

use App\Services\StoreMigrationExporter;
use Illuminate\Console\Command;

class ExportStoreBundle extends Command
{
    protected $signature = 'hotashkom:export-store
        {output? : Output directory path for manifest.json and media/}
        {--without-orders : Exclude users, orders, and order notes}
        {--without-integrations : Exclude courier, SMS, and analytics credentials}';

    protected $description = 'Export this HotashKom store into a portable bundle for EcomBooster tenant migration';

    public function handle(StoreMigrationExporter $exporter): int
    {
        $output = $this->argument('output') ?: storage_path('app/migration-exports/'.now()->format('Ymd-His'));
        $includeOrders = ! $this->option('without-orders');
        $includeIntegrations = ! $this->option('without-integrations');

        $this->info('Exporting HotashKom store data...');
        $meta = $exporter->writeBundle($output, $includeOrders, $includeIntegrations);

        $this->line('Bundle written to: '.$output);
        $this->line('Counts: '.json_encode($meta['counts'], JSON_UNESCAPED_UNICODE));
        $this->line('Media copied: '.$meta['media_copied'].' (missing: '.$meta['media_missing'].')');

        return self::SUCCESS;
    }
}
