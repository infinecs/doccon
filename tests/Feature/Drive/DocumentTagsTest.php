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

class DocumentTagsTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_a_user_with_view_access_can_add_a_tag_to_a_document(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openTagEditor', $document->id)
            ->set('newTagName', 'Contract')
            ->call('addTag')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('tags', ['name' => 'Contract']);
        $this->assertTrue($document->fresh()->tags->pluck('name')->contains('Contract'));
    }

    public function test_adding_the_same_tag_name_reuses_the_existing_tag_case_insensitively(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $tag = Tag::factory()->create(['name' => 'Urgent']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openTagEditor', $document->id)
            ->set('newTagName', 'urgent')
            ->call('addTag')
            ->assertHasNoErrors();

        $this->assertSame(1, Tag::count());
        $this->assertTrue($document->fresh()->tags->pluck('id')->contains($tag->id));
    }

    public function test_a_tag_name_is_required(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openTagEditor', $document->id)
            ->set('newTagName', '')
            ->call('addTag')
            ->assertHasErrors('newTagName');
    }

    public function test_a_user_can_remove_a_tag_from_a_document(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $tag = Tag::factory()->create();
        $document->tags()->attach($tag);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openTagEditor', $document->id)
            ->call('removeTag', $tag->id)
            ->assertHasNoErrors();

        $this->assertFalse($document->fresh()->tags->pluck('id')->contains($tag->id));
        $this->assertDatabaseHas('tags', ['id' => $tag->id]);
    }

    public function test_a_user_without_view_access_cannot_tag_a_document(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $owner->id, 'access' => 'viewer']);
        $document = Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('openTagEditor', $document->id)
            ->assertForbidden();
    }

    public function test_filtering_by_tag_only_shows_documents_with_that_tag(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        $tagged = Document::factory()->for($folder)->for($user)->create(['original_name' => 'tagged.pdf', 'status' => Document::STATUS_APPROVED]);
        $untagged = Document::factory()->for($folder)->for($user)->create(['original_name' => 'untagged.pdf', 'status' => Document::STATUS_APPROVED]);
        $tag = Tag::factory()->create();
        $tagged->tags()->attach($tag);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('tagFilter', (string) $tag->id);

        $names = $component->get('documents')->pluck('original_name');

        $this->assertTrue($names->contains('tagged.pdf'));
        $this->assertFalse($names->contains('untagged.pdf'));
    }
}
