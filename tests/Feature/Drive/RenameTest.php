<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class RenameTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_the_owner_can_rename_a_document(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['original_name' => 'old.pdf']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('startRename', "document-{$document->id}")
            ->assertSet('renamingName', 'old.pdf')
            ->set('renamingName', 'new-name.pdf')
            ->call('saveRename')
            ->assertHasNoErrors();

        $this->assertSame('new-name.pdf', $document->fresh()->original_name);
    }

    public function test_the_owner_can_rename_a_folder(): void
    {
        $owner = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create(['name' => 'Old Name']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('startRename', "folder-{$folder->id}")
            ->set('renamingName', 'New Name')
            ->call('saveRename')
            ->assertHasNoErrors();

        $this->assertSame('New Name', $folder->fresh()->name);
    }

    public function test_renaming_a_folder_to_a_name_that_already_exists_as_a_sibling_fails(): void
    {
        $owner = User::factory()->create();
        $parent = Folder::factory()->for($owner)->create();
        $existing = Folder::factory()->for($owner)->create(['parent_id' => $parent->id, 'name' => 'Taken']);
        $folder = Folder::factory()->for($owner)->create(['parent_id' => $parent->id, 'name' => 'Original']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('startRename', "folder-{$folder->id}")
            ->set('renamingName', 'Taken')
            ->call('saveRename')
            ->assertHasErrors('renamingName');

        $this->assertSame('Original', $folder->fresh()->name);
    }

    public function test_a_name_is_required(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['original_name' => 'keep.pdf']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('startRename', "document-{$document->id}")
            ->set('renamingName', '')
            ->call('saveRename')
            ->assertHasErrors('renamingName');

        $this->assertSame('keep.pdf', $document->fresh()->original_name);
    }

    public function test_a_non_owner_cannot_rename_a_document(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['original_name' => 'protected.pdf', 'status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('startRename', "document-{$document->id}")
            ->assertForbidden();

        $this->assertSame('protected.pdf', $document->fresh()->original_name);
    }
}
