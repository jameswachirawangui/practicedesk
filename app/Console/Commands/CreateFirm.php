<?php

namespace App\Console\Commands;

use App\Http\Controllers\PeopleController;
use App\Models\Firm;
use App\Models\User;
use App\Support\FirmSetup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateFirm extends Command
{
    protected $signature = 'firm:create {name? : The firm’s name} {partner? : The first partner’s name} {email? : Their email} {--domain= : The firm’s own web address, such as time.example.co.ke}';

    protected $description = 'Set up a new firm with its first partner, starter grades and services';

    public function handle(): int
    {
        $name = $this->argument('name') ?? $this->ask('Firm name');
        $partner = $this->argument('partner') ?? $this->ask('First partner’s name');
        $email = $this->argument('email') ?? $this->ask('Their email');
        $slug = Str::slug((string) $name);
        if (! $slug || ! $partner || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give a firm name, a partner’s name and a valid email.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists() || Firm::where('slug', $slug)->exists()) {
            $this->error('That firm or email already exists.');

            return self::FAILURE;
        }
        $user = DB::transaction(function () use ($name, $slug, $partner, $email) {
            $firm = Firm::create(['name' => $name, 'slug' => $slug, 'domain' => $this->option('domain'), 'color' => config('practicedesk.default_color')]);

            return FirmSetup::starter($firm, $partner, $email);
        });
        $this->info("{$name} is ready.");
        $this->line('Sign-in page: '.route('login.firm', $slug));
        $this->line('Send this link to '.$partner.' to choose a password. It works for 3 days:');
        $this->line(PeopleController::newLink($user));

        return self::SUCCESS;
    }
}
