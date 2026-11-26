<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateAdmin extends Command
{
    protected $signature = 'chatbot:create-admin {email} {--name=Admin} {--password=}';

    protected $description = 'Buat atau perbarui akun admin dashboard';

    public function handle(): int
    {
        $password = $this->option('password') ?: $this->secret('Kata sandi (minimal 8 karakter)');

        if (strlen((string) $password) < 8) {
            $this->error('Kata sandi minimal 8 karakter.');

            return self::FAILURE;
        }

        User::updateOrCreate(
            ['email' => $this->argument('email')],
            ['name' => $this->option('name'), 'password' => $password],
        );

        $this->info('Akun admin siap: '.$this->argument('email'));

        return self::SUCCESS;
    }
}
