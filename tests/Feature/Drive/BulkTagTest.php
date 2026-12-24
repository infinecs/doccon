<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class BulkTagTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_applying_a_bulk_tag_adds_it_to_every_selected_document(): void
    {
        $owner = User::factory()->create();
        $documentA = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $documentB = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$documentA->id}", "document-{$documentB->id}"])
            ->set('newBulkTagName', 'Contract')
            ->call('applyBulkTag')
            ->assertHasNoErrors()
            ->assertSet('selected', []);

        $this->assertSame(1, Tag::count());
        $this->assertTrue($documentA->fresh()->tags->pluck('name')->contains('Contract'));
        $this->assertTrue($documentB->fresh()->tags->pluck('name')->contains('Contract'));
    }

    public function test_a_bulk_tag_reuses_an_existing_tag_case_insensitively(): void
    {
        $owner = User::factory()->create();
        $tag = Tag::factory()->create(['name' => 'Urgent']);
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$document->id}"])
            ->set('newBulkTagName', 'urgent')
            ->call('applyBulkTag')
            ->assertHasNoErrors();

        $this->assertSame(1, Tag::count());
        $this->assertTrue($document->fresh()->tags->pluck('id')->contains($tag->id));
    }

    public function test_bulk_tag_skips_folders_in_the_selection(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$document->id}", "folder-{$folder->id}"])
            ->set('newBulkTagName', 'Reviewed')
            ->call('applyBulkTag')
            ->assertHasNoErrors();

        $this->assertTrue($document->fresh()->tags->pluck('name')->contains('Reviewed'));
    }

    public function test_bulk_tag_skips_documents_the_user_cannot_tag(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $owner->id, 'access' => 'viewer']);
        $privateDocument = Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'status' => Document::STATUS_PENDING]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$privateDocument->id}"])
            ->set('newBulkTagName', 'Nope')
            ->call('applyBulkTag')
            ->assertHasErrors('newBulkTagName');

        $this->assertSame(0, $privateDocument->fresh()->tags->count());
    }

    public function test_a_tag_name_is_required_for_bulk_tagging(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$document->id}"])
            ->set('newBulkTagName', '')
            ->call('applyBulkTag')
            ->assertHasErrors('newBulkTagName');
    }
}
