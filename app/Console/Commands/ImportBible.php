<?php

namespace App\Console\Commands;

use App\Services\Bible\BibleImporter;
use Database\Seeders\BibleCuratedSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bible:import {path? : A verse-per-line, CSV or JSON file (defaults to the bundled King James Version)} {--code=KJV : Short translation code} {--name=King James Version} {--partial : Accept a file that does not contain the whole Bible}')]
#[Description('Import a Bible translation (the bundled KJV by default) and add the starter records')]
class ImportBible extends Command
{
    public function handle(BibleImporter $importer): int
    {
        try {
            $count = $importer->import((string) ($this->argument('path') ?? base_path('assets/bibles/bible.json')), (string) $this->option('code'), (string) $this->option('name'), (bool) $this->option('partial'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->callSilently('db:seed', ['--class' => BibleCuratedSeeder::class, '--force' => true]);
        $this->info("Imported {$count} verses. Review the pending records on the Bible admin page.");

        return self::SUCCESS;
    }
}
