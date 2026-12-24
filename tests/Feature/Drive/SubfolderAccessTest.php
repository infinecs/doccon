<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class SubfolderAccessTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected User $owner;

    protected User $viewer;

    protected User $editor;

    protected User $outsider;

    protected Folder $parent;

    protected Folder $grandchild;

    protected Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        [$this->owner, $this->viewer, $this->editor, $this->outsider] = User::factory()->count(4)->create()->all();

        $this->parent = Folder::factory()->for($this->owner)->create(['name' => 'Restricted']);
        $child = Folder::factory()->for($this->editor)->create(['name' => 'Child', 'parent_id' => $this->parent->id]);
        $this->grandchild = Folder::factory()->for($this->editor)->create(['name' => 'Grandchild', 'parent_id' => $child->id]);

        $this->grant($this->parent, $this->viewer, 'viewer');
        $this->grant($this->parent, $this->editor, 'editor');

        $this->document = Document::factory()->for($this->grandchild)->for($this->editor)->create([
            'original_name' => 'secret-plan.txt',
            'status' => Document::STATUS_APPROVED,
        ]);
        Storage::disk('local')->put($this->document->path, 'secret');
    }

    protected function grant(Folder $folder, User $user, string $access): void
    {
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $user->id, 'access' => $access]);
    }

    public function test_an_outsider_cannot_reach_files_in_a_subfolder_of_a_restricted_folder(): void
    {
        $this->assertTrue($this->grandchild->isRestricted());
        $this->assertFalse($this->grandchild->userHasAccess($this->outsider));
        $this->assertFalse($this->grandchild->userCanEdit($this->outsider));

        $this->actingAs($this->outsider)->get(route('documents.download', $this->document))->assertForbidden();

        $component = Livewire::actingAs($this->outsider)->test(DriveIndex::class)->set('search', 'secret-plan');
        $this->assertCount(0, $component->get('items'));

        $component->set('search', 'Grandchild');
        $this->assertCount(0, $component->get('items'));
    }

    public function test_the_parents_access_levels_apply_in_subfolders(): void
    {
        $this->assertTrue($this->grandchild->userHasAccess($this->viewer));
        $this->assertFalse($this->grandchild->userCanEdit($this->viewer));
        $this->assertTrue($this->grandchild->userCanEdit($this->editor));
    }

    public function test_the_parents_owner_keeps_access_to_subfolders_other_people_created(): void
    {
        $this->assertTrue($this->grandchild->userHasAccess($this->owner));
        $this->assertTrue($this->grandchild->userCanEdit($this->owner));
    }

    public function test_a_subfolder_with_its_own_list_uses_that_instead(): void
    {
        $this->grant($this->grandchild, $this->outsider, 'viewer');

        $this->assertTrue($this->grandchild->userHasAccess($this->outsider));
        $this->assertFalse($this->grandchild->userHasAccess($this->viewer));
        $this->assertFalse($this->parent->userHasAccess($this->outsider));
    }

    public function test_subfolders_of_an_open_folder_stay_open(): void
    {
        $open = Folder::factory()->for($this->owner)->create();
        $child = Folder::factory()->for($this->owner)->create(['parent_id' => $open->id]);

        $this->assertFalse($child->isRestricted());
        $this->assertTrue($child->userCanEdit($this->outsider));
    }

    public function test_the_parents_approvers_review_and_are_notified_about_subfolder_uploads(): void
    {
        Notification::fake();

        $approver = User::factory()->approver()->create();
        $otherManager = User::factory()->approver()->create();
        $this->grant($this->parent, $approver, 'approver');

        Livewire::actingAs($this->editor)
            ->test(DriveIndex::class, ['folderId' => $this->grandchild->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('new.pdf', '%PDF-1.4 test')])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $upload = Document::where('original_name', 'new.pdf')->sole();

        $this->assertTrue(Gate::forUser($approver)->allows('review', $upload));
        $this->assertFalse(Gate::forUser($otherManager)->allows('review', $upload));
        Notification::assertSentTo($approver, DocumentPendingApproval::class);
        Notification::assertNotSentTo($otherManager, DocumentPendingApproval::class);
    }

    public function test_the_access_window_says_which_folder_the_list_comes_from(): void
    {
        Livewire::actingAs($this->editor)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $this->grandchild->id)
            ->assertSeeHtml('This folder follows the access list of &ldquo;Restricted&rdquo;')
            ->call('closeFolderSettings')
            ->call('openFolderDetails', $this->grandchild->id)
            ->assertSeeHtml('Follows the access list of &ldquo;Restricted&rdquo;')
            ->assertSee($this->viewer->name);
    }

    public function test_copying_a_folder_leaves_out_what_the_person_cannot_open(): void
    {
        $locked = Folder::factory()->for($this->owner)->create(['name' => 'Locked', 'parent_id' => $this->parent->id]);
        $this->grant($locked, $this->owner, 'viewer');
        $hidden = Document::factory()->for($locked)->for($this->owner)->create(['original_name' => 'hidden.txt', 'status' => Document::STATUS_APPROVED]);
        $pending = Document::factory()->for($this->parent)->for($this->owner)->create(['original_name' => 'pending.txt', 'status' => Document::STATUS_PENDING]);
        Storage::disk('local')->put($hidden->path, 'x');
        Storage::disk('local')->put($pending->path, 'x');

        Livewire::actingAs($this->viewer)
            ->test(DriveIndex::class)
            ->call('openCopyModal', "folder-{$this->parent->id}")
            ->set('destinationFolderId', $this->sharedFolder()->id)
            ->call('confirmCopy')
            ->assertHasNoErrors();

        $this->assertSame(['secret-plan.txt'], Document::where('user_id', $this->viewer->id)->pluck('original_name')->all());
        $this->assertFalse(Folder::where('user_id', $this->viewer->id)->where('name', 'Locked')->exists());
    }

    public function test_move_and_copy_only_offer_folders_the_person_can_edit(): void
    {
        $mine = Document::factory()->for($this->viewer)->create(['folder_id' => null]);
        $open = Folder::factory()->for($this->owner)->create(['name' => 'Open']);

        foreach (['openMoveModal', 'openCopyModal'] as $openModal) {
            $offered = Livewire::actingAs($this->viewer)
                ->test(DriveIndex::class)
                ->call($openModal, "document-{$mine->id}")
                ->get('destinationFolders');

            $this->assertSame([$open->id, $this->sharedFolder()->id], $offered->pluck('id')->all());
        }
    }

    public function test_a_viewer_cannot_move_or_copy_into_a_view_only_folder(): void
    {
        $file = Document::factory()->for($this->viewer)->create(['folder_id' => null]);
        $folder = Folder::factory()->for($this->viewer)->create(['name' => 'Mine']);
        Storage::disk('local')->put($file->path, 'x');
        $documents = Document::count();
        $folders = Folder::count();

        foreach (["document-{$file->id}", "folder-{$folder->id}"] as $key) {
            foreach (['openMoveModal' => 'confirmMove', 'openCopyModal' => 'confirmCopy'] as $openModal => $confirm) {
                foreach ([$this->parent->id, $this->grandchild->id] as $destination) {
                    Livewire::actingAs($this->viewer)
                        ->test(DriveIndex::class)
                        ->call($openModal, $key)
                        ->set('destinationFolderId', $destination)
                        ->call($confirm)
                        ->assertForbidden();
                }
            }
        }

        $this->assertSame($this->sharedFolder()->id, $file->fresh()->folder_id);
        $this->assertNull($folder->fresh()->parent_id);
        $this->assertSame($documents, Document::count());
        $this->assertSame($folders, Folder::count());
    }

    public function test_an_editor_can_move_and_copy_into_the_folder(): void
    {
        $file = Document::factory()->for($this->editor)->create(['folder_id' => null, 'original_name' => 'mine.txt']);
        Storage::disk('local')->put($file->path, 'x');

        foreach (['openCopyModal' => 'confirmCopy', 'openMoveModal' => 'confirmMove'] as $openModal => $confirm) {
            Livewire::actingAs($this->editor)
                ->test(DriveIndex::class)
                ->call($openModal, "document-{$file->id}")
                ->set('destinationFolderId', $this->parent->id)
                ->call($confirm)
                ->assertHasNoErrors();
        }

        $this->assertSame($this->parent->id, $file->fresh()->folder_id);
        $this->assertSame(2, Document::where('folder_id', $this->parent->id)->count());
    }

    public function test_duplicating_in_place_needs_edit_access_to_the_containing_folder(): void
    {
        // Uploaded while they could still edit; they've since been made view-only.
        $file = Document::factory()->for($this->parent)->for($this->viewer)->create();
        $folder = Folder::factory()->for($this->viewer)->create(['parent_id' => $this->parent->id]);
        Storage::disk('local')->put($file->path, 'x');

        Livewire::actingAs($this->viewer)->test(DriveIndex::class)->call('duplicateDocument', $file->id)->assertForbidden();
        Livewire::actingAs($this->viewer)->test(DriveIndex::class)->call('duplicateFolder', $folder->id)->assertForbidden();

        FolderPermission::where('folder_id', $this->parent->id)->where('user_id', $this->viewer->id)->update(['access' => 'editor']);

        Livewire::actingAs($this->viewer)->test(DriveIndex::class)->call('duplicateDocument', $file->id)->assertOk();
        Livewire::actingAs($this->viewer)->test(DriveIndex::class)->call('duplicateFolder', $folder->id)->assertOk();

        $this->assertSame(2, Document::where('folder_id', $this->parent->id)->where('user_id', $this->viewer->id)->count());
        $this->assertSame(2, Folder::where('parent_id', $this->parent->id)->where('user_id', $this->viewer->id)->count());
    }
}
