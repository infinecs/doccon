<?php

namespace Tests\Feature;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use App\Notifications\DocumentReviewed;
use App\Notifications\FolderAccessGranted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_a_user_can_turn_off_email_for_pending_approvals(): void
    {
        $user = User::factory()->create(['notify_email_pending_approval' => true]);

        $this->actingAs($user);

        Volt::test('profile.update-notification-preferences-form')
            ->set('notify_email_pending_approval', false)
            ->call('updateNotificationPreferences')
            ->assertHasNoErrors();

        $this->assertFalse($user->fresh()->notify_email_pending_approval);
    }

    public function test_disabling_pending_approval_email_still_sends_the_in_app_notification(): void
    {
        Notification::fake();

        $uploader = User::factory()->create();
        $manager = User::factory()->approver()->create(['notify_email_pending_approval' => false]);
        $file = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($uploader)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$file])
            ->call('uploadFiles');

        Notification::assertSentTo($manager, DocumentPendingApproval::class, function ($notification, $channels) {
            return ! in_array('mail', $channels, true) && in_array('database', $channels, true);
        });
    }

    public function test_disabling_document_reviewed_email_stops_the_mail_channel(): void
    {
        Notification::fake();

        $owner = User::factory()->create(['notify_email_document_reviewed' => false]);
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)->test(Approvals::class)->call('approve', $document->id);

        Notification::assertSentTo($owner, DocumentReviewed::class, function ($notification, $channels) {
            return ! in_array('mail', $channels, true);
        });
    }

    public function test_disabling_folder_access_email_stops_the_mail_channel(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $grantee = User::factory()->create(['notify_email_folder_access_granted' => false]);
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $grantee->id)
            ->set('newPermissionAccess', 'viewer')
            ->call('addFolderUser');

        Notification::assertSentTo($grantee, FolderAccessGranted::class, function ($notification, $channels) {
            return ! in_array('mail', $channels, true);
        });
    }
}
