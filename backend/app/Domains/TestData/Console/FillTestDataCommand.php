<?php

namespace App\Domains\TestData\Console;

use App\Domains\TestData\TestDataReset;
use App\Domains\TestData\TestDataSet;
use Illuminate\Console\Command;

/**
 * Fills the development environment with the test data set (ADR 0167). Refuses unless the stack switched it on
 * (`TESTDATA=aan` in the stack's .env, set only by the host task for apps01), so it never runs on the VPS stack that
 * follows master. Servertaak 0002 runs it after every update; it only adds what is missing.
 */
final class FillTestDataCommand extends Command
{
    protected $signature = 'testdata:vullen
        {--opnieuw : Testdata eerst weghalen (met alles wat er tijdens het testen bij kwam) en vers opbouwen}
        {--weg : Testdata alleen weghalen}';

    protected $description = 'Vul de ontwikkelomgeving met herkenbare testdata (TEST-nummers); accounts blijven ongemoeid';

    public function handle(TestDataSet $set, TestDataReset $reset): int
    {
        if (config('app.testdata') !== true) {
            $this->error('Testdata staat uit op deze omgeving (TESTDATA=aan ontbreekt). Alleen de ontwikkelomgeving vult testdata.');

            return self::FAILURE;
        }

        if ($this->option('opnieuw') === true || $this->option('weg') === true) {
            $this->info('Testdata weggehaald: '.$reset->remove().' rijen.');
            if ($this->option('weg') === true) {
                return self::SUCCESS;
            }
        }

        $added = $set->fill();
        if ($added === []) {
            $this->info('Testdata is compleet; niets toegevoegd.');

            return self::SUCCESS;
        }
        foreach ($added as $kind => $count) {
            $this->info("Toegevoegd: {$count} {$kind}");
        }

        return self::SUCCESS;
    }
}
