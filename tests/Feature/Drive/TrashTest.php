<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index;
use App\Livewire\Drive\Trash;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_deleting_a_document_moves_it_to_trash_without_removing_the_file(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/report.pdf', 'contents');
        $document = Document::factory()->for($user)->create(['path' => 'documents/report.pdf']);

        Livewire::actingAs($user)
            ->test(Index::class)
            ->call('deleteDocument', $document->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted($document);
        Storage::disk('local')->assertExists('documents/report.pdf');

        Livewire::actingAs($user)
            ->test(Trash::class)
            ->assertCount('trashedDocuments', 1);
    }

    public function test_a_user_can_restore_a_document_they_deleted(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        $document = Document::factory()->for($user)->create(['folder_id' => $folder->id]);
        $document->update(['deleted_by' => $user->id]);
        $document->delete();

        Livewire::actingAs($user)
            ->test(Trash::class)
            ->call('restoreDocument', $document->id)
            ->assertHasNoErrors();

        $this->assertNotNull(Document::find($document->id));
        $this->assertNull($document->fresh()->deleted_by);
        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'action' => DocumentActivity::ACTION_RESTORED,
        ]);
    }

    public function test_restoring_a_document_whose_folder_is_still_trashed_moves_it_to_root(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        $document = Document::factory()->for($user)->create(['folder_id' => $folder->id]);
        $document->update(['deleted_by' => $user->id]);
        $document->delete();
        $folder->update(['deleted_by' => $user->id]);
        $folder->delete();

        Livewire::actingAs($user)
            ->test(Trash::class)
            ->call('restoreDocument', $document->id)
            ->assertHasNoErrors();

        $this->assertNull($document->fresh()->folder_id);
    }

    public function test_permanently_deleting_a_folder_also_purges_any_documents_still_pointing_at_it(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        Storage::disk('local')->put('documents/nested.pdf', 'contents');
        $document = Document::factory()->for($user)->create(['folder_id' => $folder->id, 'path' => 'documents/nested.pdf']);
        $document->update(['deleted_by' => $user->id]);
        $document->delete();
        $folder->update(['deleted_by' => $user->id]);
        $folder->delete();

        Livewire::actingAs($user)
            ->test(Trash::class)
            ->call('permanentlyDeleteFolder', $folder->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('folders', ['id' => $folder->id]);
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing('documents/nested.pdf');
    }

    public function test_a_user_cannot_restore_or_permanently_delete_someone_elses_trashed_document(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create();
        $document->update(['deleted_by' => $owner->id]);
        $document->delete();

        Livewire::actingAs($stranger)
            ->test(Trash::class)
            ->call('restoreDocument', $document->id)
            ->assertForbidden();

        Livewire::actingAs($stranger)
            ->test(Trash::class)
            ->call('permanentlyDeleteDocument', $document->id)
            ->assertForbidden();
    }

    public function test_permanently_deleting_a_document_removes_the_file_and_forces_deletion(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/report.pdf', 'contents');
        $document = Document::factory()->for($user)->create(['path' => 'documents/report.pdf']);
        $document->update(['deleted_by' => $user->id]);
        $document->delete();

        Livewire::actingAs($user)
            ->test(Trash::class)
            ->call('permanentlyDeleteDocument', $document->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing('documents/report.pdf');
    }

    public function test_admin_can_see_and_manage_everyones_trash(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->for($owner)->create();
        $document->update(['deleted_by' => $owner->id]);
        $document->delete();

        Livewire::actingAs($admin)
            ->test(Trash::class)
            ->assertCount('trashedDocuments', 1)
            ->call('restoreDocument', $document->id)
            ->assertHasNoErrors();
    }

    public function test_empty_trash_permanently_removes_everything_the_user_can_see(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/a.pdf', 'a');
        $documentA = Document::factory()->for($user)->create(['path' => 'documents/a.pdf']);
        $documentA->update(['deleted_by' => $user->id]);
        $documentA->delete();

        $folder = Folder::factory()->for($user)->create();
        $folder->update(['deleted_by' => $user->id]);
        $folder->delete();

        Livewire::actingAs($user)
            ->test(Trash::class)
            ->call('emptyTrash')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('documents', ['id' => $documentA->id]);
        $this->assertDatabaseMissing('folders', ['id' => $folder->id]);
        Storage::disk('local')->assertMissing('documents/a.pdf');
    }
}
