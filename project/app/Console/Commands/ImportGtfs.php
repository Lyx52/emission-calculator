<?php

namespace App\Console\Commands;

use App\Services\GtfsImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ImportGtfs extends Command
{
    protected $signature = 'gtfs:import {source? : URL or path of a GTFS zip (defaults to services.gtfs.url)}';

    protected $description = 'Replace bus stops, routes, trips and calendars with a GTFS feed';

    public function handle(GtfsImporter $importer): int
    {
        $source = $this->argument('source') ?: config('services.gtfs.url');
        $download = null;

        try {
            if (str_starts_with($source, 'http://') || str_starts_with($source, 'https://')) {
                $this->info("Downloading {$source}");
                $download = tempnam(sys_get_temp_dir(), 'gtfs');
                Http::timeout(600)->sink($download)->get($source)->throw();
                $source = $download;
            }

            $this->info('Importing, this takes a few minutes');
            $counts = $importer->import($source);
        } finally {
            if ($download) {
                @unlink($download);
            }
        }

        $this->table(['Data', 'Rows'], collect($counts)->map(fn ($rows, $name) => [$name, $rows])->values()->all());

        return self::SUCCESS;
    }
}
