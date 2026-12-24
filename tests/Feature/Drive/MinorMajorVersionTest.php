<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use App\Services\DocumentVersioning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\Concerns\MakesPdfs;
use Tests\TestCase;

class MinorMajorVersionTest extends TestCase
{
    use EveryoneSharesATeam, MakesPdfs, RefreshDatabase;

    protected User $owner;

    protected User $manager;

    protected Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();

        $this->owner = User::factory()->create();
        $this->manager = User::factory()->approver()->create();

        Storage::disk('local')->put('documents/v1.pdf', $this->pdf('first wording'));
        $this->document = Document::factory()->for($this->owner)->create([
            'original_name' => 'Policy.pdf',
            'path' => 'documents/v1.pdf',
            'mime_type' => 'application/pdf',
            'status' => Document::STATUS_APPROVED,
        ]);
    }

    protected function addVersion(string $type, string $notes = '', string $contents = 'new wording'): void
    {
        Livewire::actingAs($this->owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openNewVersion', $this->document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('A different name.pdf', $this->pdf($contents)))
            ->set('newVersionChangeType', $type)
            ->set('newVersionNotes', $notes)
            ->call('saveNewVersion')
            ->assertHasNoErrors();

        $this->document = $this->document->fresh();
    }

    protected function approve(): void
    {
        Livewire::actingAs($this->manager)->test(Approvals::class)->call('approve', $this->document->id)->assertHasNoErrors();

        $this->document = $this->document->fresh();
    }

    public function test_minor_and_major_changes_number_the_versions_and_keep_the_name(): void
    {
        $this->assertSame('1', $this->document->version_label);

        foreach ([['minor', '1.1'], ['minor', '1.2'], ['major', '2'], ['minor', '2.1']] as [$type, $label]) {
            $this->addVersion($type);
            $this->assertSame($label, $this->document->pendingVersion->version_label);

            $this->approve();
            $this->assertSame($label, $this->document->version_label);
            $this->assertSame('Policy.pdf', $this->document->original_name);
        }

        $this->assertSame(['2', '1.2', '1.1', '1'], $this->document->versions->pluck('version_label')->all());
    }

    public function test_minor_versions_go_past_nine(): void
    {
        $this->document->update(['version_label' => '1.9']);

        $this->assertSame('1.10', $this->document->nextVersionLabel('minor'));

        $this->document->update(['version_label' => '1.10']);
        $this->assertSame('1.11', $this->document->nextVersionLabel('minor'));
    }

    public function test_labels_in_the_history_are_not_used_again(): void
    {
        $this->addVersion('minor');
        $this->addVersion('minor');
        $this->assertSame('1.2', $this->document->pendingVersion->version_label);

        $this->addVersion('major');
        $this->addVersion('major');
        $this->assertSame('3', $this->document->pendingVersion->version_label);
    }

    public function test_the_comment_follows_the_version_through_approval(): void
    {
        $this->addVersion('minor', 'Fixed the phone number');

        Notification::assertSentTo($this->manager, DocumentPendingApproval::class, fn ($notification) => str_contains((string) $notification->toMail($this->manager)->render(), 'Fixed the phone number')
            && str_contains($notification->toArray($this->manager)['message'], 'version 1.1'));

        Livewire::actingAs($this->manager)->test(Approvals::class)
            ->assertSee('New version 1.1')
            ->assertSee('Minor change')
            ->assertSee('Fixed the phone number');

        $this->approve();
        $this->assertSame('Fixed the phone number', $this->document->change_notes);
        $this->assertDatabaseHas('document_reviews', ['document_id' => $this->document->id, 'version_label' => '1.1']);

        Livewire::actingAs($this->owner)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openVersionHistory', $this->document->id)
            ->assertSee('Version 1.1')
            ->assertSee('Fixed the phone number');
    }

    public function test_an_unknown_kind_of_change_is_refused(): void
    {
        Livewire::actingAs($this->owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openNewVersion', $this->document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('new.pdf', $this->pdf('x')))
            ->set('newVersionChangeType', 'huge')
            ->call('saveNewVersion')
            ->assertHasErrors('newVersionChangeType');

        $this->assertNull($this->document->fresh()->pendingVersion);
    }

    public function test_uploading_a_file_with_the_same_name_asks_what_changed(): void
    {
        Livewire::actingAs($this->owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('Other.pdf', $this->pdf('x'))])
            ->assertDontSee('What kind of change is this?')
            ->set('uploads', [UploadedFile::fake()->createWithContent('Policy.pdf', $this->pdf('x'))])
            ->assertSee('What kind of change is this?')
            ->set('uploadChangeType', 'major')
            ->set('uploadNotes', 'Rewritten')
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $version = $this->document->fresh()->pendingVersion;
        $this->assertSame(['2', 'major', 'Rewritten'], [$version->version_label, $version->change_type, $version->change_notes]);
    }

    public function test_an_approver_previews_the_waiting_version_and_approves_it(): void
    {
        $this->addVersion('minor', 'Fixed the phone number');
        $version = $this->document->pendingVersion;
        $url = route('documents.versions.preview', [$this->document, $version]);

        Livewire::actingAs($this->manager)->test(Approvals::class)
            ->assertDontSee($url)
            ->call('openPreview', $this->document->id)
            ->assertSee($url)
            ->call('approve', $this->document->id)
            ->assertHasNoErrors()
            ->assertSet('previewingId', null);

        $this->assertSame('1.1', $this->document->fresh()->version_label);
        $this->assertDatabaseHas('document_accesses', ['document_id' => $this->document->id, 'user_id' => $this->manager->id]);
    }

    public function test_a_preview_never_switches_to_a_version_uploaded_later(): void
    {
        $this->addVersion('minor');
        $approvals = Livewire::actingAs($this->manager)->test(Approvals::class);

        $this->addVersion('minor');
        $newer = route('documents.versions.preview', [$this->document, $this->document->pendingVersion]);

        $this->actingAs($this->manager);
        $approvals->call('openPreview', $this->document->id)
            ->assertHasErrors('review')
            ->assertSet('previewingId', null)
            ->call('openPreview', $this->document->id)
            ->assertSee($newer);
    }

    public function test_people_who_cannot_approve_in_the_folder_cannot_preview(): void
    {
        $this->addVersion('minor');
        $folder = Folder::factory()->for($this->owner)->create();
        $folder->permissions()->create(['user_id' => User::factory()->approver()->create()->id, 'access' => 'approver']);
        $this->document->update(['folder_id' => $folder->id]);

        Livewire::actingAs($this->manager)->test(Approvals::class)
            ->call('openPreview', $this->document->id)
            ->assertForbidden();
    }

    public function test_a_previewed_html_file_is_served_as_plain_text(): void
    {
        Storage::disk('local')->put('documents/page.html', '<script>alert(1)</script>');
        $this->document->update(['original_name' => 'page.html', 'path' => 'documents/page.html', 'mime_type' => 'text/html']);

        $response = $this->actingAs($this->owner)->get(route('documents.preview', $this->document))->assertOk();

        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
    }

    public function test_an_approver_previews_the_text_of_the_waiting_word_file(): void
    {
        $docx = function (string $text): string {
            $path = tempnam(sys_get_temp_dir(), 'docx');
            $zip = new \ZipArchive;
            $zip->open($path, \ZipArchive::OVERWRITE);
            $zip->addFromString('word/document.xml', "<w:document><w:p><w:t>{$text}</w:t></w:p></w:document>");
            $zip->close();

            return tap(file_get_contents($path), fn () => unlink($path));
        };

        Storage::disk('local')->put('documents/v1.docx', $docx('Old wording'));
        $this->document->update(['original_name' => 'Policy.docx', 'path' => 'documents/v1.docx', 'mime_type' => Document::MIME_DOCX]);

        // Submitted before every file had to be a PDF.
        Storage::disk('local')->put('documents/v2.docx', $docx('Fresh wording'));
        app(DocumentVersioning::class)->submit($this->document, 'documents/v2.docx', Document::MIME_DOCX, 10, $this->owner);

        Livewire::actingAs($this->manager)->test(Approvals::class)
            ->call('openPreview', $this->document->id)
            ->assertSee('Fresh wording')
            ->assertDontSee('Old wording');
    }
}
