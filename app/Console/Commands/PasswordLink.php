<?php

namespace App\Console\Commands;

use App\Http\Controllers\PeopleController;
use App\Models\User;
use Illuminate\Console\Command;

class PasswordLink extends Command
{
    protected $signature = 'user:link {email}';

    protected $description = 'Create a link for someone to choose a new password, for when no partner can sign in';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->where('active', true)->first();
        if (! $user) {
            $this->error('No active account has that email.');

            return self::FAILURE;
        }
        $this->line(PeopleController::newLink($user));

        return self::SUCCESS;
    }
}
