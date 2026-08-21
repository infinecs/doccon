<?php

namespace Tests\Feature\Drive;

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
use Tests\TestCase;

class EmailNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_uploading_a_document_emails_managers_via_the_mail_channel(): void
    {
        Notification::fake();

        $uploader = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $file = UploadedFile::fake()->create('report.pdf', 100, 'application/pdf');

        Livewire::actingAs($uploader)
            ->test(DriveIndex::class)
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        Notification::assertSentTo($manager, DocumentPendingApproval::class, function ($notification, $channels) {
            return in_array('mail', $channels, true);
        });
    }

    public function test_the_pending_approval_mail_contains_the_document_name_and_a_review_link(): void
    {
        $manager = User::factory()->manager()->create();
        $uploader = User::factory()->create();
        $document = Document::factory()->for($uploader)->create(['original_name' => 'invoice.pdf']);

        $mail = (new DocumentPendingApproval($document))->toMail($manager);

        $rendered = $mail->render();
        $this->assertStringContainsString('invoice.pdf', $rendered);
        $this->assertStringContainsString(route('drive.approvals'), $rendered);
    }

    public function test_approving_a_document_emails_the_owner(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)->test(Approvals::class)->call('approve', $document->id);

        Notification::assertSentTo($owner, DocumentReviewed::class, function ($notification, $channels) {
            return in_array('mail', $channels, true);
        });
    }

    public function test_the_rejection_mail_includes_the_reason(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $document = Document::factory()->for($owner)->create([
            'status' => Document::STATUS_REJECTED,
            'approved_by' => $manager->id,
            'rejection_reason' => 'Wrong file format',
        ]);

        $rendered = (new DocumentReviewed($document))->toMail($owner)->render();

        $this->assertStringContainsString('rejected', $rendered);
        $this->assertStringContainsString('Wrong file format', $rendered);
    }

    public function test_granting_folder_access_emails_the_grantee(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $grantee = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $grantee->id)
            ->set('newPermissionAccess', 'viewer')
            ->call('addFolderUser')
            ->assertHasNoErrors();

        Notification::assertSentTo($grantee, FolderAccessGranted::class, function ($notification, $channels) {
            return in_array('mail', $channels, true);
        });
    }
}
