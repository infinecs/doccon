<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\DocumentComment;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use App\Notifications\DocumentCommented;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class DocumentCommentsTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_a_user_with_view_access_can_comment_on_a_document(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openComments', $document->id)
            ->set('newCommentBody', 'Looks good to me.')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('document_comments', [
            'document_id' => $document->id,
            'user_id' => $owner->id,
            'body' => 'Looks good to me.',
        ]);
    }

    public function test_a_comment_requires_a_non_empty_body(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openComments', $document->id)
            ->set('newCommentBody', '')
            ->call('addComment')
            ->assertHasErrors('newCommentBody');
    }

    public function test_a_user_without_view_access_cannot_comment(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $owner->id, 'access' => 'viewer']);
        $document = Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('openComments', $document->id)
            ->assertForbidden();

        $this->assertDatabaseCount('document_comments', 0);
    }

    public function test_commenting_notifies_the_document_owner_but_not_the_commenter_themselves(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $commenter = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $commenter->id, 'access' => 'viewer']);
        $document = Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($commenter)
            ->test(DriveIndex::class)
            ->call('openComments', $document->id)
            ->set('newCommentBody', 'When will this be approved?')
            ->call('addComment')
            ->assertHasNoErrors();

        Notification::assertSentTo($owner, DocumentCommented::class);
        Notification::assertNotSentTo($commenter, DocumentCommented::class);
    }

    public function test_the_owner_commenting_on_their_own_document_does_not_notify_themselves(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openComments', $document->id)
            ->set('newCommentBody', 'Note to self.')
            ->call('addComment')
            ->assertHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_the_author_or_an_admin_can_delete_a_comment_but_others_cannot(): void
    {
        $owner = User::factory()->create();
        $author = User::factory()->create();
        $stranger = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $comment = DocumentComment::create(['document_id' => $document->id, 'user_id' => $author->id, 'body' => 'hi']);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('deleteComment', $comment->id)
            ->assertForbidden();
        $this->assertNotNull($comment->fresh());

        Livewire::actingAs($admin)
            ->test(DriveIndex::class)
            ->call('deleteComment', $comment->id)
            ->assertHasNoErrors();
        $this->assertNull($comment->fresh());
    }
}
