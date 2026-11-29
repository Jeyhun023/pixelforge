<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class GrantAdmin extends Command
{
    protected $signature = 'users:admin
        {email : The user\'s email address}
        {--revoke : Remove operator access instead}';

    protected $description = 'Give a user operator access to the spend report (or revoke it)';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user with that email address.');

            return self::FAILURE;
        }

        $user->is_admin = ! $this->option('revoke');
        $user->save();

        $this->info($user->is_admin ? "{$user->email} is now an operator." : "{$user->email} is no longer an operator.");

        return self::SUCCESS;
    }
}
