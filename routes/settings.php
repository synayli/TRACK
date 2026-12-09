<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'force-password-change'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')
        ->name('profile.edit');
});

Route::middleware(['auth', 'verified', 'force-password-change'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')
        ->name('appearance.edit');
});

Route::middleware(['auth', 'force-password-change'])->group(function () {
    Route::livewire('settings/security', 'pages::settings.security')
        ->name('security.edit');
});