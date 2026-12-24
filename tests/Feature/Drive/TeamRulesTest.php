<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\Team;
use App\Models\User;
use App\Services\DocumentVersioning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The ground rules: superadmins and admins can do everything, approvers approve in their
 * own teams, and users upload in their own teams and only preview everybody else's files.
 */
class TeamRulesTest extends TestCase
{
    use RefreshDatabase;

    protected Team $finance;

    protected Team $quality;

    protected User $member;

    protected User $approver;

    protected User $outsider;

    protected User $otherApprover;

    protected User $admin;

    protected Folder $folder;

    protected Folder $subfolder;

    protected Document $approved;

    protected Document $pending;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();

        $this->finance = Team::create(['name' => 'Finance']);
        $this->quality = Team::create(['name' => 'Quality']);

        $this->member = User::factory()->create();
        $this->approver = User::factory()->approver()->create();
        $this->outsider = User::factory()->create();
        $this->otherApprover = User::factory()->approver()->create();
        $this->admin = User::factory()->admin()->create();

        $this->finance->members()->attach([$this->member->id, $this->approver->id]);
        $this->quality->members()->attach([$this->outsider->id, $this->otherApprover->id]);

        $this->folder = Folder::factory()->for($this->admin)->create(['name' => 'Budgets', 'team_id' => $this->finance->id]);
        $this->subfolder = Folder::factory()->for($this->admin)->create(['name' => 'This year', 'parent_id' => $this->folder->id]);
        $this->approved = $this->file('approved.txt', Document::STATUS_APPROVED);
        $this->pending = $this->file('pending.txt', Document::STATUS_PENDING);
    }

    protected function file(string $name, string $status): Document
    {
        Storage::disk('local')->put("documents/{$name}", 'contents');

        return Document::factory()->for($this->member)->for($this->subfolder)->create([
            'original_name' => $name, 'path' => "documents/{$name}", 'mime_type' => 'text/plain', 'status' => $status,
        ]);
    }

    protected function drive(User $user, ?Folder $folder = null)
    {
        return Livewire::actingAs($user)->test(DriveIndex::class, ['folderId' => $folder?->id]);
    }

    public function test_people_upload_and_create_folders_only_in_their_own_teams(): void
    {
        $file = fn () => [UploadedFile::fake()->createWithContent('new.pdf', '%PDF-1.4 test')];

        foreach ([$this->member, $this->approver, $this->admin] as $i => $person) {
            $this->drive($person, $this->subfolder)->set('uploads', $file())->call('uploadFiles')->assertHasNoErrors()->assertOk();
            $this->drive($person, $this->subfolder)->set('newFolderName', "Folder {$i}")->call('createFolder')->assertHasNoErrors()->assertOk();
            Document::where('original_name', 'new.pdf')->forceDelete();
        }

        foreach ([$this->outsider, $this->otherApprover] as $person) {
            $this->drive($person, $this->subfolder)->set('uploads', $file())->call('uploadFiles')->assertForbidden();
            $this->drive($person, $this->subfolder)->set('newFolderName', 'Nope')->call('createFolder')->assertForbidden();
        }

        $this->assertSame(3, Folder::where('parent_id', $this->subfolder->id)->count());
        $this->assertFalse(Document::where('original_name', 'new.pdf')->exists());
    }

    public function test_only_admins_upload_outside_any_folder(): void
    {
        foreach ([[$this->member, 403], [$this->approver, 403], [$this->admin, 200]] as [$person, $status]) {
            $this->drive($person)->set('uploads', [UploadedFile::fake()->createWithContent('top.pdf', '%PDF-1.4 test')])->call('uploadFiles')->assertStatus($status);
        }

        $this->assertSame($this->admin->id, Document::where('original_name', 'top.pdf')->sole()->user_id);
    }

    public function test_a_new_top_level_folder_goes_to_one_of_the_persons_teams(): void
    {
        $this->drive($this->member)->set('newFolderName', 'Invoices')->call('createFolder')->assertHasNoErrors();
        $this->assertSame($this->finance->id, Folder::where('name', 'Invoices')->sole()->team_id);

        // Someone in two teams has to say which, and can't pick one they aren't in.
        $other = Team::create(['name' => 'Legal']);
        $this->finance->members()->attach($this->outsider);
        $this->drive($this->outsider)->set('newFolderName', 'Shared')->call('createFolder')->assertHasErrors('newFolderTeamId')
            ->set('newFolderTeamId', (string) $other->id)->call('createFolder')->assertHasErrors('newFolderTeamId')
            ->set('newFolderTeamId', (string) $this->quality->id)->call('createFolder')->assertHasNoErrors();
        $this->assertSame($this->quality->id, Folder::where('name', 'Shared')->sole()->team_id);

        $this->drive(User::factory()->create())->set('newFolderName', 'Teamless')->call('createFolder')->assertForbidden();
    }

    public function test_other_teams_can_preview_approved_files_but_not_take_a_copy(): void
    {
        foreach ([$this->outsider, $this->otherApprover] as $person) {
            $this->actingAs($person);
            $this->get(route('documents.preview', $this->approved))->assertOk();
            $this->get(route('documents.download', $this->approved))->assertForbidden();
            $this->get(route('documents.preview', $this->pending))->assertForbidden();

            $drive = $this->drive($person, $this->subfolder)->assertSee('approved.txt')->assertDontSee('pending.txt');
            $drive->call('openPreview', $this->approved->id)->assertOk()->assertDontSee(route('documents.download', $this->approved));

            foreach (['openCopyModal' => "document-{$this->approved->id}", 'openTagEditor' => $this->approved->id, 'openNewVersion' => $this->approved->id,
                'downloadFolder' => $this->folder->id, 'deleteDocument' => $this->approved->id, 'openShareLinks' => "document-{$this->approved->id}"] as $method => $argument) {
                $this->drive($person, $this->subfolder)->call($method, $argument)->assertForbidden();
            }
            $this->drive($person, $this->subfolder)->set('selected', ["document-{$this->approved->id}"])->call('bulkDownload')->assertForbidden();
        }

        foreach ([$this->member, $this->approver, $this->admin] as $person) {
            $this->actingAs($person)->get(route('documents.download', $this->approved))->assertOk();
        }
    }

    public function test_old_versions_cannot_be_downloaded_by_other_teams(): void
    {
        $version = $this->approved->versions()->create(['version_number' => 0, 'path' => $this->approved->path, 'mime_type' => 'text/plain', 'size' => 1, 'status' => 'approved', 'uploaded_by' => $this->member->id]);

        $this->actingAs($this->outsider)->get(route('documents.versions.download', [$this->approved, $version]))->assertForbidden();
        $this->actingAs($this->outsider)->get(route('documents.versions.preview', [$this->approved, $version]))->assertOk();
        $this->actingAs($this->member)->get(route('documents.versions.download', [$this->approved, $version]))->assertOk();
    }

    public function test_approvers_only_see_and_approve_files_of_their_own_teams(): void
    {
        $this->assertSame([$this->approver->id], app(DocumentVersioning::class)->approversFor($this->pending)->pluck('id')->all());

        Livewire::actingAs($this->otherApprover)->test(Approvals::class)->assertDontSee('pending.txt')->call('approve', $this->pending->id)->assertForbidden();
        Livewire::actingAs($this->member)->test(Approvals::class)->assertForbidden();

        // An approver can be in several teams.
        $this->finance->members()->attach($this->otherApprover);
        Livewire::actingAs($this->otherApprover)->test(Approvals::class)->assertSee('pending.txt')->call('approve', $this->pending->id)->assertOk();
        $this->assertTrue($this->pending->fresh()->isApproved());
    }

    public function test_admins_are_asked_when_the_team_has_no_approver_who_can(): void
    {
        $this->pending->update(['user_id' => $this->approver->id]);

        $this->assertSame([$this->admin->id], app(DocumentVersioning::class)->approversFor($this->pending->fresh())->pluck('id')->all());
        $this->assertTrue(Gate::forUser($this->admin)->allows('review', $this->pending->fresh()));
    }

    public function test_only_admins_and_the_teams_approvers_can_share(): void
    {
        $allowed = fn (User $user) => [Gate::forUser($user)->allows('share', $this->approved), Gate::forUser($user)->allows('share', $this->folder)];

        $this->assertSame([true, true], $allowed($this->admin));
        $this->assertSame([true, true], $allowed($this->approver));
        $this->assertSame([false, false], $allowed($this->member));
        $this->assertSame([false, false], $allowed($this->otherApprover));
    }

    public function test_a_restricted_folder_stays_private_even_from_its_own_team(): void
    {
        FolderPermission::create(['folder_id' => $this->folder->id, 'user_id' => $this->outsider->id, 'access' => 'viewer']);

        foreach ([$this->approver, $this->otherApprover, User::factory()->create()] as $person) {
            $this->actingAs($person)->get(route('documents.preview', $this->approved))->assertForbidden();
            $this->assertFalse($this->folder->userCanApprove($person));
        }

        $this->actingAs($this->outsider)->get(route('documents.preview', $this->approved))->assertOk();
        $this->actingAs($this->outsider)->get(route('documents.download', $this->approved))->assertForbidden();
    }

    public function test_an_access_list_cannot_let_another_team_upload(): void
    {
        $this->drive($this->admin)->call('openFolderSettings', $this->folder->id)
            ->set('newPermissionUserId', (string) $this->outsider->id)->set('newPermissionAccess', 'editor')->call('addFolderUser')->assertHasErrors('newPermissionUserId')
            ->set('newPermissionTeamId', (string) $this->quality->id)->call('addFolderTeam')->assertHasErrors('newPermissionTeamId')
            ->set('newPermissionAccess', 'viewer')->call('addFolderTeam')->assertHasNoErrors();

        // Even one from before this rule.
        FolderPermission::create(['folder_id' => $this->folder->id, 'user_id' => $this->outsider->id, 'access' => 'editor']);
        $this->assertFalse($this->folder->userCanEdit($this->outsider));
    }

    public function test_only_admins_choose_a_folders_team_and_everything_inside_follows(): void
    {
        $this->folder->update(['user_id' => $this->member->id]);
        $this->drive($this->member)->call('openFolderSettings', $this->folder->id)->assertOk()
            ->set('managingFolderTeamId', (string) $this->quality->id)->call('saveFolderTeam')->assertForbidden();

        $this->drive($this->admin)->call('openFolderSettings', $this->folder->id)
            ->set('managingFolderTeamId', (string) $this->quality->id)->call('saveFolderTeam')->assertHasNoErrors();

        $subfolder = $this->subfolder->fresh();
        $this->assertTrue($subfolder->userCanEdit($this->outsider));
        $this->assertFalse($subfolder->userCanEdit($this->member));
    }

    public function test_a_moved_folder_follows_its_new_parent_and_keeps_its_team_at_the_top(): void
    {
        $this->drive($this->admin)->call('openMoveModal', "folder-{$this->subfolder->id}")->call('confirmMove')->assertHasNoErrors();
        $this->assertSame($this->finance->id, $this->subfolder->fresh()->team_id);

        $quality = Folder::factory()->for($this->admin)->create(['team_id' => $this->quality->id]);
        $this->drive($this->admin)->call('moveItemToFolder', "folder-{$this->subfolder->id}", $quality->id)->assertOk();
        $this->assertSame($this->quality->id, $this->subfolder->fresh()->teamFolder()->team_id);
    }

    public function test_people_who_left_the_team_lose_control_of_what_they_uploaded(): void
    {
        $this->finance->members()->detach($this->member);

        foreach (['organize', 'delete', 'addVersion'] as $ability) {
            $this->assertFalse(Gate::forUser($this->member->fresh())->allows($ability, $this->approved->fresh()), $ability);
        }
    }

    public function test_a_folder_without_a_team_is_only_for_admins_until_it_gets_one(): void
    {
        $old = Folder::factory()->for($this->member)->create(['team_id' => null]);

        $this->assertFalse($old->userCanEdit($this->member));
        $this->assertFalse($old->userCanApprove($this->approver));
        $this->assertTrue($old->userCanEdit($this->admin));

        // Its owner can still move it into their team.
        $this->drive($this->member)->call('moveItemToFolder', "folder-{$old->id}", $this->folder->id)->assertOk();
        $this->assertTrue($old->fresh()->userCanEdit($this->member));
    }
}
