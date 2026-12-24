<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ShareController;
use App\Livewire\Admin\AuditLog;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\UserForm;
use App\Livewire\Admin\Users;
use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\DocumentList;
use App\Livewire\Drive\Index as DriveIndex;
use App\Livewire\Drive\Trash as DriveTrash;
use App\Livewire\Teams\Index as TeamsIndex;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('drive.index') : view('welcome');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::get('s/{token}', [ShareController::class, 'show'])->name('share.show');
Route::post('s/{token}/unlock', [ShareController::class, 'unlock'])->name('share.unlock');
Route::get('s/{token}/download', [ShareController::class, 'download'])->name('share.download');
Route::get('s/{token}/files/{document}', [ShareController::class, 'viewFile'])->whereNumber('document')->name('share.files.view');
Route::get('s/{token}/files/{document}/download', [ShareController::class, 'downloadFile'])->whereNumber('document')->name('share.files.download');

Route::middleware(['auth', 'verified'])->group(function () {
    // Everybody used to start on a dashboard; this keeps old bookmarks working.
    Route::get('dashboard', fn () => redirect()->route('drive.index'));

    Route::get('drive', DriveIndex::class)->name('drive.index');
    Route::get('drive/approvals', Approvals::class)->name('drive.approvals');
    Route::get('drive/trash', DriveTrash::class)->name('drive.trash');
    Route::get('documents', DocumentList::class)->name('documents.index');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::get('documents/{document}/preview', [DocumentController::class, 'preview'])->name('documents.preview');
    Route::get('documents/{document}/versions/{version}/download', [DocumentController::class, 'downloadVersion'])->name('documents.versions.download');
    Route::get('documents/{document}/versions/{version}/preview', [DocumentController::class, 'previewVersion'])->name('documents.versions.preview');

    Route::get('teams', TeamsIndex::class)->name('teams.index');

    Route::get('admin/dashboard', Dashboard::class)->name('admin.dashboard');
    Route::get('admin/users', Users::class)->name('admin.users');
    Route::get('admin/users/create', UserForm::class)->name('admin.users.create');
    Route::get('admin/users/{user}/edit', UserForm::class)->name('admin.users.edit');
    Route::get('admin/audit-log', AuditLog::class)->name('admin.audit-log');
});

require __DIR__.'/auth.php';
