<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Livewire\Layout\Notifications;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\Team;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use App\Notifications\DocumentReviewed;
use App\Notifications\FolderAccessGranted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_uploading_a_file_notifies_managers_but_not_the_uploader(): void
    {
        Notification::fake();

        $uploader = User::factory()->create();
        $manager = User::factory()->approver()->create();
        $staff = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($uploader)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        Notification::assertSentTo($manager, DocumentPendingApproval::class);
        Notification::assertNotSentTo($uploader, DocumentPendingApproval::class);
        Notification::assertNotSentTo($staff, DocumentPendingApproval::class);
    }

    public function test_uploading_into_a_folder_with_specific_approvers_only_notifies_them(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $folderApprover = User::factory()->approver()->create();
        $otherManager = User::factory()->approver()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $folderApprover->id, 'access' => 'approver']);

        $file = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($owner)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        Notification::assertSentTo($folderApprover, DocumentPendingApproval::class);
        Notification::assertNotSentTo($otherManager, DocumentPendingApproval::class);
    }

    public function test_approving_a_document_notifies_its_owner(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('approve', $document->id)
            ->assertHasNoErrors();

        Notification::assertSentTo($owner, DocumentReviewed::class, function ($notification) {
            return $notification->document->isApproved();
        });
    }

    public function test_rejecting_a_document_notifies_its_owner_with_the_reason(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('startReject', $document->id)
            ->set('rejectionReason', 'Wrong format')
            ->call('reject')
            ->assertHasNoErrors();

        Notification::assertSentTo($owner, DocumentReviewed::class, function ($notification) {
            return $notification->document->isRejected() && $notification->document->rejection_reason === 'Wrong format';
        });
    }

    public function test_granting_a_user_folder_access_notifies_them(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $grantee = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $grantee->id)
            ->set('newPermissionAccess', 'viewer')
            ->call('addFolderUser')
            ->assertHasNoErrors();

        Notification::assertSentTo($grantee, FolderAccessGranted::class);
    }

    public function test_granting_a_team_folder_access_notifies_every_member(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $memberA = User::factory()->create();
        $memberB = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach([$owner->id, $memberA->id, $memberB->id]);
        $folder = Folder::factory()->for($owner)->create(['team_id' => $team->id]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionTeamId', $team->id)
            ->set('newPermissionAccess', 'editor')
            ->call('addFolderTeam')
            ->assertHasNoErrors();

        Notification::assertSentTo($memberA, FolderAccessGranted::class);
        Notification::assertSentTo($memberB, FolderAccessGranted::class);
    }

    public function test_the_notification_bell_shows_unread_count_and_can_mark_all_read(): void
    {
        $user = User::factory()->create();
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($user)->create();

        $manager->notify(new DocumentPendingApproval($document));
        $manager->notify(new DocumentPendingApproval($document));

        Livewire::actingAs($manager)
            ->test(Notifications::class)
            ->assertSet('unreadCount', 2)
            ->call('markAllAsRead')
            ->assertSet('unreadCount', 0);
    }
}
