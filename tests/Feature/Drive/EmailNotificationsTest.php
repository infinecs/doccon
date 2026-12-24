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
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class EmailNotificationsTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_uploading_a_document_emails_managers_via_the_mail_channel(): void
    {
        Notification::fake();

        $uploader = User::factory()->create();
        $manager = User::factory()->approver()->create();
        $file = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($uploader)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        Notification::assertSentTo($manager, DocumentPendingApproval::class, function ($notification, $channels) {
            return in_array('mail', $channels, true);
        });
    }

    public function test_the_pending_approval_mail_contains_the_document_name_and_a_review_link(): void
    {
        $manager = User::factory()->approver()->create();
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
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)->test(Approvals::class)->call('approve', $document->id);

        Notification::assertSentTo($owner, DocumentReviewed::class, function ($notification, $channels) {
            return in_array('mail', $channels, true);
        });
    }

    public function test_the_rejection_mail_includes_the_reason(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->approver()->create();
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
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $grantee->id)
            ->set('newPermissionAccess', 'viewer')
            ->call('addFolderUser')
            ->assertHasNoErrors();

        Notification::assertSentTo($grantee, FolderAccessGranted::class, function ($notification, $channels) {
            return in_array('mail', $channels, true);
        });
    }

    public function test_an_upload_succeeds_and_tells_every_approver_when_the_mail_server_is_down(): void
    {
        $this->breakMail();

        $uploader = User::factory()->create();
        $managers = User::factory()->approver()->count(2)->create();

        Livewire::actingAs($uploader)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test')])
            ->call('uploadFiles')
            ->assertHasNoErrors()
            ->assertSet('showUploadModal', false);

        $this->assertNotNull(Document::where('original_name', 'report.pdf')->sole()->approvers_notified_at);
        $managers->each(fn (User $manager) => $this->assertSame(1, $manager->notifications()->count()));
    }

    public function test_approving_succeeds_when_the_mail_server_is_down(): void
    {
        $this->breakMail();

        $owner = User::factory()->create();
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)->test(Approvals::class)->call('approve', $document->id)->assertOk();

        $this->assertTrue($document->fresh()->isApproved());
        $this->assertSame(1, $owner->notifications()->count());
    }

    /**
     * Point mail at a port nothing listens on, so every email fails to send.
     */
    protected function breakMail(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 3,
        ]);
    }

    public function test_emails_carry_the_branding_and_show_what_people_typed_as_it_was(): void
    {
        $approver = User::factory()->approver()->create();
        $document = Document::factory()->create(['original_name' => 'a & b.pdf', 'change_notes' => "First *line*\n\n- <b>second</b> [x](http://evil.test)"]);

        $mail = (new DocumentPendingApproval($document))->toMail($approver);
        $html = (string) $mail->render();

        $this->assertStringContainsString(asset('images/logo.png'), $html);
        $this->assertStringContainsString('a &amp; b.pdf', $html);
        $this->assertStringContainsString('First *line*<br><br>- &lt;b&gt;second&lt;/b&gt; [x](http://evil.test)', $html);

        $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());
        $this->assertStringContainsString('Document: a & b.pdf', $text);
        $this->assertStringNotContainsString('<table', $text);
    }
}
