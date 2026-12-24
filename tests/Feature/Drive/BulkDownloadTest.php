<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class BulkDownloadTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_a_user_can_bulk_download_selected_documents_as_a_zip(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();

        $documentA = Document::factory()->for($folder)->for($user)->create(['original_name' => 'alpha.pdf', 'status' => Document::STATUS_APPROVED]);
        $documentB = Document::factory()->for($folder)->for($user)->create(['original_name' => 'beta.pdf', 'status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($documentA->path, 'alpha contents');
        Storage::disk('local')->put($documentB->path, 'beta contents');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('selected', ["document-{$documentA->id}", "document-{$documentB->id}"])
            ->call('bulkDownload')
            ->assertFileDownloaded();
    }

    public function test_bulk_download_skips_documents_the_user_cannot_view(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();

        $ownDocument = Document::factory()->for($folder)->for($owner)->create(['original_name' => 'mine.pdf', 'status' => Document::STATUS_APPROVED]);
        $othersPendingDocument = Document::factory()->for($folder)->for($owner)->create(['original_name' => 'private.pdf', 'status' => Document::STATUS_PENDING]);
        Storage::disk('local')->put($ownDocument->path, 'mine');
        Storage::disk('local')->put($othersPendingDocument->path, 'private');

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$ownDocument->id}", "document-{$othersPendingDocument->id}"])
            ->call('bulkDownload')
            ->assertFileDownloaded();
    }

    public function test_bulk_download_is_forbidden_when_the_user_can_access_nothing_selected(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();

        $pendingDocument = Document::factory()->for($folder)->for($owner)->create(['status' => Document::STATUS_PENDING]);
        Storage::disk('local')->put($pendingDocument->path, 'secret');

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$pendingDocument->id}"])
            ->call('bulkDownload')
            ->assertForbidden();
    }

    public function test_bulk_download_includes_a_selected_folder_as_a_zip_directory(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        $document = Document::factory()->for($folder)->for($user)->create(['original_name' => 'inside.pdf', 'status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'inside contents');

        Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('selected', ["folder-{$folder->id}"])
            ->call('bulkDownload')
            ->assertFileDownloaded($folder->name.'.zip');
    }
}
