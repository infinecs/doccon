<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ShareLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_the_owner_can_create_a_share_link_for_their_document(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "document-{$document->id}")
            ->call('createShareLink')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('share_links', ['document_id' => $document->id, 'created_by' => $owner->id]);
    }

    public function test_a_non_owner_cannot_create_a_share_link(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "document-{$document->id}")
            ->assertForbidden();

        $this->assertDatabaseCount('share_links', 0);
    }

    public function test_a_public_visitor_can_view_and_download_an_approved_document_via_a_valid_link(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'file contents');
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        $this->get(route('share.show', $link->token))->assertOk()->assertSee($document->original_name);
        $this->get(route('share.download', $link->token))->assertOk();

        $this->assertSame(1, $link->fresh()->access_count);
    }

    public function test_a_pending_documents_share_link_is_gone(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        $this->get(route('share.show', $link->token))->assertStatus(410);
    }

    public function test_an_expired_share_link_is_gone(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $link->forceFill(['expires_at' => now()->subDay()])->save();

        $this->get(route('share.show', $link->token))->assertStatus(410);
    }

    public function test_a_password_protected_link_requires_the_correct_password(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'secret contents');
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $link->forceFill(['password_hash' => Hash::make('letmein')])->save();

        $this->get(route('share.show', $link->token))->assertViewIs('share.password');
        $this->get(route('share.download', $link->token))->assertForbidden();

        $this->post(route('share.unlock', $link->token), ['password' => 'wrong'])->assertSessionHasErrors('password');

        $this->post(route('share.unlock', $link->token), ['password' => 'letmein'])->assertRedirect(route('share.show', $link->token));
        $this->get(route('share.show', $link->token))->assertViewIs('share.show');
        $this->get(route('share.download', $link->token))->assertOk();
    }

    public function test_a_folder_share_link_zips_only_approved_documents(): void
    {
        $owner = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        $approved = Document::factory()->for($folder)->for($owner)->create(['original_name' => 'approved.txt', 'status' => Document::STATUS_APPROVED]);
        $pending = Document::factory()->for($folder)->for($owner)->create(['original_name' => 'pending.txt', 'status' => Document::STATUS_PENDING]);
        Storage::disk('local')->put($approved->path, 'approved contents');
        Storage::disk('local')->put($pending->path, 'pending contents');

        $link = ShareLink::create(['folder_id' => $folder->id, 'created_by' => $owner->id]);

        $this->get(route('share.show', $link->token))->assertOk()->assertSee('approved.txt')->assertDontSee('pending.txt');
        $this->get(route('share.download', $link->token))->assertOk();
    }

    public function test_copy_share_link_creates_one_when_none_exists_and_dispatches_the_url(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseCount('share_links', 1);
    }

    public function test_copy_share_link_reuses_an_existing_simple_link_instead_of_creating_another(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $existing = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseCount('share_links', 1);
        $this->assertSame($existing->id, ShareLink::sole()->id);
    }

    public function test_copy_share_link_skips_password_protected_or_expired_links_and_creates_a_fresh_one(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        $protected = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $protected->forceFill(['password_hash' => Hash::make('secret')])->save();

        $expired = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $expired->forceFill(['expires_at' => now()->subDay()])->save();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseCount('share_links', 3);
    }

    public function test_a_non_owner_cannot_copy_create_a_share_link(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertForbidden();

        $this->assertDatabaseCount('share_links', 0);
    }

    public function test_copy_share_link_works_for_folders_too(): void
    {
        $owner = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "folder-{$folder->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseHas('share_links', ['folder_id' => $folder->id]);
    }

    public function test_creating_a_private_link_syncs_the_chosen_authorized_users(): void
    {
        $owner = User::factory()->create();
        $allowed = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "document-{$document->id}")
            ->set('newShareVisibility', 'private')
            ->set('newShareAuthorizedUserIds', [$allowed->id])
            ->call('createShareLink')
            ->assertHasNoErrors();

        $link = ShareLink::sole();
        $this->assertTrue($link->isPrivate());
        $this->assertTrue($link->authorizedUsers->pluck('id')->contains($allowed->id));
    }

    public function test_a_guest_visiting_a_private_link_is_redirected_to_login(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);

        $this->get(route('share.show', $link->token))->assertRedirect(route('login'));
        $this->get(route('share.download', $link->token))->assertRedirect(route('login'));
    }

    public function test_a_signed_in_user_not_on_the_allow_list_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);

        $this->actingAs($stranger)->get(route('share.show', $link->token))->assertForbidden();
    }

    public function test_an_authorized_user_can_view_a_private_link(): void
    {
        $owner = User::factory()->create();
        $allowed = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'private contents');
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);
        $link->authorizedUsers()->attach($allowed);

        $this->actingAs($allowed)->get(route('share.show', $link->token))->assertOk();
        $this->actingAs($allowed)->get(route('share.download', $link->token))->assertOk();
    }

    public function test_the_creator_and_an_admin_can_always_open_their_own_private_link(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);

        $this->actingAs($owner)->get(route('share.show', $link->token))->assertOk();
        $this->actingAs($admin)->get(route('share.show', $link->token))->assertOk();
    }

    public function test_copy_share_link_never_reuses_a_private_link_as_the_quick_public_link(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseCount('share_links', 2);
        $this->assertDatabaseHas('share_links', ['document_id' => $document->id, 'visibility' => ShareLink::VISIBILITY_PUBLIC]);
    }

    public function test_revoking_a_link_removes_it(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "document-{$document->id}")
            ->call('revokeShareLink', $link->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('share_links', ['id' => $link->id]);
        $this->get(route('share.show', $link->token))->assertNotFound();
    }
}
