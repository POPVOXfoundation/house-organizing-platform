<?php

use App\Livewire\CommitteeDirectory;
use App\Livewire\CommitteeWorkbench;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('committees.show', ['committee' => 'HSIF', 'view' => 'D']))->name('home');

Route::get('/committees', CommitteeDirectory::class)->name('committees.index');
Route::get('/committees/{committee}', CommitteeWorkbench::class)->name('committees.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
