<?php

use App\Livewire\Conversations;
use App\Livewire\Dashboard;
use App\Livewire\KnowledgeBases;
use App\Livewire\Login;
use App\Livewire\Settings;
use App\Livewire\Unanswered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/login', Login::class)->middleware('guest')->name('login');

Route::middleware('auth')->group(function () {
    Route::get('/', Dashboard::class)->name('dashboard');
    Route::get('/knowledge-base', KnowledgeBases::class)->name('knowledge-bases');
    Route::get('/percakapan', Conversations::class)->name('conversations');
    Route::get('/tidak-terjawab', Unanswered::class)->name('unanswered');
    Route::get('/pengaturan', Settings::class)->name('settings');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
