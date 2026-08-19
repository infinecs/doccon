<?php

use App\Http\Controllers\DocumentController;
use App\Livewire\Admin\Users;
use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Livewire\Teams\Index as TeamsIndex;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('drive', DriveIndex::class)->name('drive.index');
    Route::get('drive/approvals', Approvals::class)->name('drive.approvals');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');

    Route::get('teams', TeamsIndex::class)->name('teams.index');

    Route::get('admin/users', Users::class)->name('admin.users');
});

require __DIR__.'/auth.php';
