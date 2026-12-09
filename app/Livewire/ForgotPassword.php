<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Lupa kata sandi')]
class ForgotPassword extends Component
{
    public string $email = '';

    public function sendResetLink(): void
    {
        $this->validate(['email' => ['required', 'email']]);

        $key = 'password-reset:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            session()->flash('status', 'Jika email tersebut terdaftar, tautan reset kata sandi akan dikirim.');

            return;
        }

        RateLimiter::hit($key, 60);
        Password::sendResetLink(['email' => $this->email]);

        session()->flash('status', 'Jika email tersebut terdaftar, tautan reset kata sandi akan dikirim.');
    }

    public function render()
    {
        return view('livewire.forgot-password');
    }
}
