<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RiskTreatmentEvidenceController;
use App\Http\Controllers\ProjectActivityEvidenceController;
use App\Http\Controllers\ProfilePhotoController;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'force-password-change', 'verified'])->group(function () {
    Route::livewire('dashboard', 'dashboard.index')->name('dashboard');
});

Route::get('/profile-photo', [ProfilePhotoController::class, 'show'])
    ->middleware(['auth', 'force-password-change'])
    ->name('profile-photo.show');

require __DIR__.'/settings.php';

Route::livewire('/risk-treatments', 'risk-treatments.index')
    ->middleware(['auth', 'force-password-change'])
    ->name('risk-treatments.index');

Route::get('/risk-treatment-evidence/{id}/download', [RiskTreatmentEvidenceController::class, 'download'])
    ->middleware(['auth', 'force-password-change'])
    ->name('risk-treatment-evidence.download');

Route::get('/project-activity-evidence/{id}/download', [ProjectActivityEvidenceController::class, 'download'])
    ->middleware(['auth', 'force-password-change'])
    ->name('project-activity-evidence.download');

Route::livewire('/audit-findings', 'audit-findings.index')
    ->middleware(['auth', 'force-password-change'])
    ->name('audit-findings.index');

Route::livewire('/project-activities', 'project-activities.index')
    ->middleware(['auth', 'force-password-change'])
    ->name('project-activities.index');

Route::livewire('/companies', 'companies.index')
    ->middleware(['auth', 'admin', 'force-password-change'])
    ->name('companies.index');

Route::livewire('/staff', 'staff.index')
    ->middleware(['auth', 'staff-admin', 'force-password-change'])
    ->name('staff.index');
