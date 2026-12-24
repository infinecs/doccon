<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\ApprovalDelegation;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use App\Notifications\ApprovalReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class ApprovalReminderTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
    }

    public function test_approvers_get_one_reminder_for_everything_that_waited_two_days_and_again_two_days_later(): void
    {
        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();
        Document::factory()->count(2)->for($owner)->create(['created_at' => now()->subHours(50)]);
        Document::factory()->for($owner)->create(['created_at' => now()->subHours(40)]);
        Document::factory()->for($owner)->create(['created_at' => now()->subWeek(), 'status' => Document::STATUS_APPROVED]);

        $this->artisan('app:remind-approvers')->assertSuccessful();
        Notification::assertSentToTimes($manager, ApprovalReminder::class, 1);
        Notification::assertSentTo($manager, ApprovalReminder::class, fn ($notification) => $notification->documents->count() === 2
            && $notification->toArray($manager)['message'] === '2 files are still waiting for your approval.'
            && str_contains($notification->toMail($manager)->render(), $owner->name));
        Notification::assertNotSentTo($owner, ApprovalReminder::class);

        $this->travel(24)->hours();
        $this->artisan('app:remind-approvers');
        Notification::assertSentToTimes($manager, ApprovalReminder::class, 2);

        $this->travel(25)->hours();
        $this->artisan('app:remind-approvers');
        Notification::assertSentToTimes($manager, ApprovalReminder::class, 3);
    }

    public function test_a_new_version_is_timed_from_when_it_was_submitted(): void
    {
        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['original_name' => 'a.txt', 'status' => Document::STATUS_APPROVED, 'created_at' => now()->subYear()]);

        Livewire::actingAs($owner)->test(DriveIndex::class)->call('openNewVersion', $document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('b.pdf', '%PDF-1.4 x'))->call('saveNewVersion')->assertHasNoErrors();

        $this->artisan('app:remind-approvers');
        Notification::assertNotSentTo($manager, ApprovalReminder::class);

        $this->travel(49)->hours();
        $this->artisan('app:remind-approvers');
        Notification::assertSentTo($manager, ApprovalReminder::class);
    }

    public function test_only_people_who_can_approve_that_folder_are_reminded_including_their_delegate(): void
    {
        $approver = User::factory()->approver()->create();
        $delegate = User::factory()->create();
        $otherManager = User::factory()->approver()->create();
        $folder = Folder::factory()->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $approver->id, 'access' => 'approver']);
        ApprovalDelegation::create(['delegator_id' => $approver->id, 'delegate_id' => $delegate->id]);
        Document::factory()->create(['folder_id' => $folder->id, 'created_at' => now()->subDays(3)]);

        $this->artisan('app:remind-approvers');

        Notification::assertSentTo([$approver, $delegate], ApprovalReminder::class);
        Notification::assertNotSentTo($otherManager, ApprovalReminder::class);
    }
}
