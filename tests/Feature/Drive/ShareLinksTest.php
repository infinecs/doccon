<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class ShareLinksTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_the_owner_can_create_a_share_link_for_their_document(): void
    {
        $owner = User::factory()->approver()->create();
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
        $owner = User::factory()->approver()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "document-{$document->id}")
            ->assertForbidden();

        $this->assertDatabaseCount('share_links', 0);
    }

    public function test_a_link_without_a_password_never_opens_for_a_guest(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'file contents');
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        $this->get(route('share.show', $link->token))
            ->assertViewIs('share.password')
            ->assertSee('Log in to your account')
            ->assertDontSee('Unlock')
            ->assertDontSee($document->original_name);
        $this->get(route('share.download', $link->token))->assertRedirect(route('share.show', $link->token));
        $this->post(route('share.unlock', $link->token), ['password' => 'anything'])->assertSessionHasErrors('password');

        $this->assertSame(0, $link->fresh()->access_count);
    }

    public function test_a_signed_in_user_who_can_open_the_file_does_not_need_the_password(): void
    {
        $owner = User::factory()->approver()->create();
        $colleague = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'file contents');
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $link->generatePassword();
        $link->save();

        $this->actingAs($colleague)->get(route('share.show', $link->token))->assertViewIs('share.show')->assertSee($document->original_name);
        $this->actingAs($colleague)->get(route('share.download', $link->token))->assertOk();

        $this->assertSame(1, $link->fresh()->access_count);
    }

    public function test_a_signed_in_user_without_access_still_needs_the_password(): void
    {
        $owner = User::factory()->approver()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $member->id, 'access' => 'viewer']);
        $document = Document::factory()->for($folder)->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'file contents');
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $password = $link->generatePassword();
        $link->save();

        $this->actingAs($stranger)->get(route('share.show', $link->token))->assertViewIs('share.password')->assertDontSee($document->original_name);
        $this->actingAs($stranger)->get(route('share.download', $link->token))->assertRedirect(route('share.show', $link->token));

        $this->actingAs($stranger)->post(route('share.unlock', $link->token), ['password' => $password]);
        $this->actingAs($stranger)->get(route('share.download', $link->token))->assertOk();
    }

    public function test_choosing_to_log_in_brings_the_visitor_back_to_the_link(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        $this->get(route('share.show', $link->token))->assertSessionHas('url.intended', route('share.show', $link->token));
    }

    public function test_a_new_password_locks_out_visitors_who_used_the_old_one(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $old = $link->generatePassword();
        $link->save();

        $this->post(route('share.unlock', $link->token), ['password' => $old]);
        $this->get(route('share.show', $link->token))->assertViewIs('share.show');

        $link->generatePassword();
        $link->save();

        $this->get(route('share.show', $link->token))->assertViewIs('share.password');
    }

    public function test_password_guessing_is_rate_limited(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $password = $link->generatePassword();
        $link->save();

        foreach (range(1, 5) as $attempt) {
            $this->post(route('share.unlock', $link->token), ['password' => 'wrong']);
        }

        $this->post(route('share.unlock', $link->token), ['password' => $password])->assertSessionHasErrors('password');
        $this->get(route('share.show', $link->token))->assertViewIs('share.password');
    }

    public function test_only_the_owner_or_an_admin_can_reset_a_link_password(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        Livewire::actingAs(User::factory()->create())->test(DriveIndex::class)->call('resetSharePassword', $link->id)->assertForbidden();
        $this->assertFalse($link->fresh()->hasPassword());

        $component = Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "document-{$document->id}")
            ->call('resetSharePassword', $link->id);

        $this->assertTrue($link->fresh()->verifyPassword($component->get('revealedSharePassword')));
    }

    public function test_a_link_created_without_typing_a_password_gets_a_generated_one(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "document-{$document->id}")
            ->call('createShareLink')
            ->assertHasNoErrors();

        $password = $component->get('revealedSharePassword');
        $component->assertSee($password);
        $this->assertTrue(ShareLink::sole()->verifyPassword($password));

        $component->call('closeShareLinks')->assertSet('revealedSharePassword', null);
    }

    public function test_a_shared_folder_leaves_out_subfolders_the_sharer_cannot_open(): void
    {
        $owner = User::factory()->approver()->create();
        $other = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create(['name' => 'Shared']);
        $open = Folder::factory()->for($other)->create(['name' => 'Open', 'parent_id' => $folder->id]);
        $locked = Folder::factory()->for($other)->create(['name' => 'Locked', 'parent_id' => $folder->id]);
        FolderPermission::create(['folder_id' => $locked->id, 'user_id' => $other->id, 'access' => 'viewer']);

        foreach ([[$open, 'ok.txt'], [$locked, 'secret.txt']] as [$in, $name]) {
            $document = Document::factory()->for($in)->for($other)->create(['original_name' => $name, 'status' => Document::STATUS_APPROVED]);
            Storage::disk('local')->put($document->path, $name);
        }

        $link = ShareLink::create(['folder_id' => $folder->id, 'created_by' => $owner->id]);
        $response = $this->actingAs($owner)->get(route('share.download', $link->token))->assertOk();

        $zip = new \ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $this->assertNotFalse($zip->locateName('Shared/Open/ok.txt'));
        $this->assertFalse($zip->locateName('Shared/Locked/secret.txt'));
        $zip->close();
        @unlink($response->getFile()->getPathname());
    }

    public function test_a_pending_documents_share_link_is_gone(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        $this->get(route('share.show', $link->token))->assertStatus(410);
    }

    public function test_an_expired_share_link_is_gone(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $link->forceFill(['expires_at' => now()->subDay()])->save();

        $this->get(route('share.show', $link->token))->assertStatus(410);
    }

    public function test_a_password_protected_link_requires_the_correct_password(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'secret contents');
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $link->forceFill(['password_hash' => Hash::make('letmein')])->save();

        $this->get(route('share.show', $link->token))->assertViewIs('share.password');
        $this->get(route('share.download', $link->token))->assertRedirect(route('share.show', $link->token));

        $this->post(route('share.unlock', $link->token), ['password' => 'wrong'])->assertSessionHasErrors('password');

        $this->post(route('share.unlock', $link->token), ['password' => 'letmein'])->assertRedirect(route('share.show', $link->token));
        $this->get(route('share.show', $link->token))->assertViewIs('share.show');
        $this->get(route('share.download', $link->token))->assertOk();
    }

    public function test_a_folder_share_link_zips_only_approved_documents(): void
    {
        $owner = User::factory()->approver()->create();
        $folder = Folder::factory()->for($owner)->create();
        $approved = Document::factory()->for($folder)->for($owner)->create(['original_name' => 'approved.txt', 'status' => Document::STATUS_APPROVED]);
        $pending = Document::factory()->for($folder)->for($owner)->create(['original_name' => 'pending.txt', 'status' => Document::STATUS_PENDING]);
        Storage::disk('local')->put($approved->path, 'approved contents');
        Storage::disk('local')->put($pending->path, 'pending contents');

        $link = ShareLink::create(['folder_id' => $folder->id, 'created_by' => $owner->id]);

        $this->actingAs($owner)->get(route('share.show', $link->token))->assertOk()->assertSee('approved.txt')->assertDontSee('pending.txt');
        $this->actingAs($owner)->get(route('share.download', $link->token))->assertOk();
    }

    public function test_copy_share_link_creates_one_when_none_exists_and_dispatches_the_url(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertDispatched('share-link-copied')
            ->assertSet('shareLinksKey', "document-{$document->id}")
            ->assertNotSet('revealedSharePassword', null);

        $this->assertTrue(ShareLink::sole()->hasPassword());
    }

    public function test_copy_share_link_reuses_the_persons_own_working_link_instead_of_creating_another(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $existing = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $existing->generatePassword();
        $existing->save();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseCount('share_links', 1);
        $this->assertSame($existing->id, ShareLink::sole()->id);
    }

    public function test_copy_share_link_skips_links_without_a_password_made_by_others_or_expired(): void
    {
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);

        $someoneElses = ShareLink::create(['document_id' => $document->id, 'created_by' => User::factory()->admin()->create()->id]);
        $someoneElses->forceFill(['password_hash' => Hash::make('secret')])->save();

        $expired = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id]);
        $expired->forceFill(['password_hash' => Hash::make('secret'), 'expires_at' => now()->subDay()])->save();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "document-{$document->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseCount('share_links', 4);
    }

    public function test_a_non_owner_cannot_copy_create_a_share_link(): void
    {
        $owner = User::factory()->approver()->create();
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
        $owner = User::factory()->approver()->create();
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('copyShareLink', "folder-{$folder->id}")
            ->assertDispatched('share-link-copied');

        $this->assertDatabaseHas('share_links', ['folder_id' => $folder->id]);
    }

    public function test_creating_a_private_link_syncs_the_chosen_authorized_users(): void
    {
        $owner = User::factory()->approver()->create();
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
        $owner = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);

        $this->get(route('share.show', $link->token))->assertRedirect(route('login'));
        $this->get(route('share.download', $link->token))->assertRedirect(route('login'));
    }

    public function test_a_signed_in_user_not_on_the_allow_list_is_forbidden(): void
    {
        $owner = User::factory()->approver()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);

        $this->actingAs($stranger)->get(route('share.show', $link->token))->assertForbidden();
    }

    public function test_an_authorized_user_can_view_a_private_link(): void
    {
        $owner = User::factory()->approver()->create();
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
        $owner = User::factory()->approver()->create();
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        $link = ShareLink::create(['document_id' => $document->id, 'created_by' => $owner->id, 'visibility' => ShareLink::VISIBILITY_PRIVATE]);

        $this->actingAs($owner)->get(route('share.show', $link->token))->assertOk();
        $this->actingAs($admin)->get(route('share.show', $link->token))->assertOk();
    }

    public function test_copy_share_link_never_reuses_a_private_link_as_the_quick_public_link(): void
    {
        $owner = User::factory()->approver()->create();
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
        $owner = User::factory()->approver()->create();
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

    public function test_the_owner_can_see_a_folder_links_current_password_again(): void
    {
        $owner = User::factory()->approver()->create();
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "folder-{$folder->id}")
            ->set('newSharePassword', 'typed-password-1')
            ->call('createShareLink')
            ->assertHasNoErrors();

        $link = ShareLink::sole();
        $this->assertNotSame('typed-password-1', $link->getRawOriginal('password_encrypted'));
        $this->assertArrayNotHasKey('password_encrypted', $link->toArray());
        $this->assertNotNull($link->password_changed_at);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "folder-{$folder->id}")
            ->assertDontSee('typed-password-1')
            ->assertSee('Show password')
            ->call('showSharePassword', $link->id)
            ->assertSet('revealedSharePassword', 'typed-password-1')
            ->assertSee('typed-password-1')
            ->call('hideSharePassword')
            ->assertSet('revealedSharePassword', null)
            ->assertDontSee('typed-password-1');
    }

    public function test_someone_who_cannot_share_the_folder_cannot_see_its_password(): void
    {
        $owner = User::factory()->approver()->create();
        $folder = Folder::factory()->for($owner)->create();
        $link = new ShareLink(['folder_id' => $folder->id, 'created_by' => $owner->id]);
        $link->generatePassword();
        $link->save();

        Livewire::actingAs(User::factory()->create())
            ->test(DriveIndex::class)
            ->call('showSharePassword', $link->id)
            ->assertForbidden();
    }

    public function test_a_password_set_before_copies_were_kept_cannot_be_shown(): void
    {
        $owner = User::factory()->approver()->create();
        $folder = Folder::factory()->for($owner)->create();
        $link = ShareLink::create(['folder_id' => $folder->id, 'created_by' => $owner->id]);
        $link->forceFill(['password_hash' => Hash::make('old-password'), 'password_changed_at' => now()])->save();

        $this->assertNull($link->fresh()->currentPassword());

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "folder-{$folder->id}")
            ->assertSee("Password can't be shown", false)
            ->assertDontSee('Show password')
            ->call('showSharePassword', $link->id)
            ->assertNotFound();
    }

    public function test_an_old_password_comes_with_advice_to_change_it(): void
    {
        $owner = User::factory()->approver()->create();
        $folder = Folder::factory()->for($owner)->create();
        $link = new ShareLink(['folder_id' => $folder->id, 'created_by' => $owner->id]);
        $link->generatePassword();
        $link->save();

        $component = Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openShareLinks', "folder-{$folder->id}")
            ->assertDontSee('We advise changing it');

        $this->travel(ShareLink::PASSWORD_MAX_AGE_DAYS + 1)->days();

        $this->assertTrue($link->fresh()->passwordIsOld());
        $component->call('openShareLinks', "folder-{$folder->id}")
            ->assertSee('We advise changing it')
            ->assertSee('Change now')
            ->call('resetSharePassword', $link->id)
            ->assertDontSee('We advise changing it');

        $this->assertFalse($link->fresh()->passwordIsOld());
    }

    /**
     * ISO (shared) > Procedures (open) > Forms (open), and ISO > HR (own access list).
     *
     * @return array{0: ShareLink, 1: array<string, Folder>, 2: array<string, Document>}
     */
    protected function sharedIsoFolder(): array
    {
        $owner = User::factory()->approver()->create();
        $other = User::factory()->create();
        $iso = Folder::factory()->for($owner)->create(['name' => 'ISO']);
        $procedures = Folder::factory()->for($owner)->create(['name' => 'Procedures', 'parent_id' => $iso->id]);
        $forms = Folder::factory()->for($owner)->create(['name' => 'Forms', 'parent_id' => $procedures->id]);
        $hr = Folder::factory()->for($other)->create(['name' => 'HR', 'parent_id' => $iso->id]);
        FolderPermission::create(['folder_id' => $hr->id, 'user_id' => $other->id, 'access' => 'viewer']);

        $documents = [];
        foreach ([
            'manual' => [$iso, 'Quality manual.pdf', 'application/pdf', Document::STATUS_APPROVED],
            'procedure' => [$procedures, 'SOP-01.txt', 'text/plain', Document::STATUS_APPROVED],
            'page' => [$procedures, 'notes.html', 'text/html', Document::STATUS_APPROVED],
            'draft' => [$procedures, 'draft.txt', 'text/plain', Document::STATUS_PENDING],
            'form' => [$forms, 'Form-A.docx', Document::MIME_DOCX, Document::STATUS_APPROVED],
            'salary' => [$hr, 'salaries.txt', 'text/plain', Document::STATUS_APPROVED],
        ] as $key => [$folder, $name, $mime, $status]) {
            $documents[$key] = Document::factory()->for($folder)->for($folder->user)->create([
                'original_name' => $name, 'mime_type' => $mime, 'status' => $status,
            ]);
            Storage::disk('local')->put($documents[$key]->path, "contents of {$name}");
        }

        $link = new ShareLink(['folder_id' => $iso->id, 'created_by' => $owner->id]);
        $link->setPassword('iso-password');
        $link->save();

        return [$link, compact('iso', 'procedures', 'forms', 'hr'), $documents];
    }

    public function test_a_visitor_with_the_password_can_browse_into_subfolders(): void
    {
        [$link, $folders] = $this->sharedIsoFolder();

        $this->get(route('share.show', $link->token))->assertViewIs('share.password');
        $this->post(route('share.unlock', $link->token), ['password' => 'iso-password']);

        $this->get(route('share.show', $link->token))
            ->assertOk()
            ->assertViewIs('share.folder')
            ->assertSee('Quality manual.pdf')
            ->assertSee('Procedures')
            ->assertDontSeeText('HR')
            ->assertDontSee('SOP-01.txt')
            ->assertSee('Download all');

        $this->get(route('share.show', [$link->token, 'folder' => $folders['procedures']->id]))
            ->assertOk()
            ->assertSee(['ISO', 'Procedures', 'Forms', 'SOP-01.txt'])
            ->assertDontSee('draft.txt')
            ->assertSee('Download folder');

        $this->get(route('share.show', [$link->token, 'folder' => $folders['forms']->id]))
            ->assertOk()
            ->assertSee('Form-A.docx');
    }

    public function test_folders_outside_the_share_or_closed_to_the_sharer_cannot_be_opened(): void
    {
        [$link, $folders] = $this->sharedIsoFolder();
        $elsewhere = Folder::factory()->create(['name' => 'Elsewhere']);
        $this->post(route('share.unlock', $link->token), ['password' => 'iso-password']);

        $this->get(route('share.show', [$link->token, 'folder' => $folders['hr']->id]))->assertNotFound();
        $this->get(route('share.show', [$link->token, 'folder' => $elsewhere->id]))->assertNotFound();
        $this->get(route('share.download', [$link->token, 'folder' => $folders['hr']->id]))->assertNotFound();
    }

    public function test_files_in_a_shared_folder_can_be_viewed_or_downloaded_one_by_one(): void
    {
        [$link, , $documents] = $this->sharedIsoFolder();
        $this->post(route('share.unlock', $link->token), ['password' => 'iso-password']);

        $view = $this->get(route('share.files.view', [$link->token, $documents['procedure']->id]))->assertOk();
        $this->assertStringContainsString('inline', $view->headers->get('Content-Disposition'));
        $this->assertSame(1, $link->fresh()->access_count);

        // HTML is shown as plain text, never run on this site.
        $page = $this->get(route('share.files.view', [$link->token, $documents['page']->id]))->assertOk();
        $this->assertStringStartsWith('text/plain', $page->headers->get('Content-Type'));
        $this->assertSame('nosniff', $page->headers->get('X-Content-Type-Options'));

        // Word files can't be shown in the browser, so they download.
        $this->get(route('share.files.view', [$link->token, $documents['form']->id]))
            ->assertRedirect(route('share.files.download', [$link->token, $documents['form']->id]));
        $download = $this->get(route('share.files.download', [$link->token, $documents['form']->id]))->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
    }

    public function test_files_that_are_not_part_of_the_share_cannot_be_opened(): void
    {
        [$link, , $documents] = $this->sharedIsoFolder();
        $outside = Document::factory()->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($outside->path, 'outside');

        // Not unlocked yet.
        $this->get(route('share.files.view', [$link->token, $documents['manual']->id]))->assertRedirect(route('share.show', $link->token));
        $this->get(route('share.files.download', [$link->token, $documents['manual']->id]))->assertRedirect(route('share.show', $link->token));

        $this->post(route('share.unlock', $link->token), ['password' => 'iso-password']);

        foreach (['salary', 'draft'] as $key) {
            $this->get(route('share.files.download', [$link->token, $documents[$key]->id]))->assertNotFound();
        }
        $this->get(route('share.files.download', [$link->token, $outside->id]))->assertNotFound();
        $this->get(route('share.files.view', [$link->token, $outside->id]))->assertNotFound();
    }

    public function test_a_subfolder_can_be_downloaded_as_a_zip(): void
    {
        [$link, $folders] = $this->sharedIsoFolder();
        $this->post(route('share.unlock', $link->token), ['password' => 'iso-password']);

        $response = $this->get(route('share.download', [$link->token, 'folder' => $folders['procedures']->id]))->assertOk();

        $zip = new \ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $this->assertNotFalse($zip->locateName('Procedures/SOP-01.txt'));
        $this->assertNotFalse($zip->locateName('Procedures/Forms/Form-A.docx'));
        $this->assertFalse($zip->locateName('Procedures/draft.txt'));
        $zip->close();
        @unlink($response->getFile()->getPathname());
    }
}
