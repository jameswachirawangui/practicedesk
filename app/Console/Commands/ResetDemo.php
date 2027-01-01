<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

class ResetDemo extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Erase the whole database and load made-up demo firms. Works only when DEMO_MODE=true.';

    public function handle(): int
    {
        if (! config('practicedesk.demo')) {
            $this->error('Refused. This erases everything, so it only runs where DEMO_MODE=true in .env.');

            return self::FAILURE;
        }
        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}
