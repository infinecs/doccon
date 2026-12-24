<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\ShareLink;
use App\Models\User;
use App\Services\PdfStamper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Smalot\PdfParser\Parser;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\Concerns\MakesPdfs;
use Tests\TestCase;
use ZipArchive;

/**
 * Only PDFs are accepted, and every one that leaves the system is watermarked.
 */
class PdfOnlyTest extends TestCase
{
    use EveryoneSharesATeam, MakesPdfs, RefreshDatabase;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();

        $this->owner = User::factory()->create(['name' => 'Ali Hassan']);
    }

    protected function document(array $attributes = []): Document
    {
        Storage::disk('local')->put('documents/v1.pdf', $this->pdf('Policy wording'));

        return Document::factory()->for($this->owner)->create([
            'original_name' => 'Policy.pdf',
            'path' => 'documents/v1.pdf',
            'status' => Document::STATUS_APPROVED,
            'approved_at' => now(),
            ...$attributes,
        ]);
    }

    protected function drive(?User $user = null)
    {
        return Livewire::actingAs($user ?? $this->owner)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id]);
    }

    protected function assertWatermarked(string $contents, string ...$phrases): void
    {
        foreach ($phrases as $phrase) {
            $this->assertStringContainsString(bin2hex($phrase), $contents);
        }

        $this->assertStringContainsString('Policy wording', (new Parser)->parseContent($contents)->getText());
    }

    public function test_other_kinds_of_file_are_refused_with_the_reason(): void
    {
        $refused = [
            'Policy.docx' => 'x',
            'renamed.pdf' => "PK\x03\x04 really a Word file",
        ];

        foreach ($refused as $name => $contents) {
            $this->drive()
                ->set('uploads', [UploadedFile::fake()->createWithContent($name, $contents)])
                ->call('uploadFiles')
                ->assertHasErrors('uploads.0')
                ->assertSee("\"{$name}\" isn't a PDF")
                // Dropped on the page, so the next drop starts afresh.
                ->assertSet('uploads', []);
        }

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_a_protected_pdf_is_accepted_with_a_warning_that_it_has_no_watermark(): void
    {
        $protected = str_replace('/Size 6', '/Size 6 /Encrypt 5 0 R', $this->pdf('Standard'));

        $this->drive()
            ->set('uploads', [UploadedFile::fake()->createWithContent('ISO 9001.pdf', $protected)])
            ->call('uploadFiles')
            ->assertHasNoErrors()
            ->assertSee('is a protected PDF');

        $this->assertSame($protected, $this->actingAs($this->owner)->get(route('documents.download', Document::sole()))->assertOk()->streamedContent());
    }

    public function test_watermarked_copies_are_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $this->pdf('Policy wording'));
        $copy = file_get_contents($path).app(PdfStamper::class)->stamp($path, 'UNCONTROLLED COPY', 'x');
        unlink($path);

        $this->drive()
            ->set('uploads', [UploadedFile::fake()->createWithContent('Policy.pdf', $copy)])
            ->call('uploadFiles')
            ->assertHasErrors('uploads.0')
            ->assertSee('watermarked copy');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_an_older_word_document_becomes_a_pdf_with_its_next_version(): void
    {
        Storage::disk('local')->put('documents/old.txt', 'old wording');
        Storage::disk('local')->put('documents/other.pdf', 'x');
        $document = $this->document(['original_name' => 'Policy.txt', 'path' => 'documents/old.txt', 'mime_type' => 'text/plain']);

        $this->drive()->call('openNewVersion', $document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('new.pdf', $this->pdf('Policy wording')))
            ->call('saveNewVersion')->assertHasNoErrors();
        $this->assertSame('Policy.txt', $document->fresh()->original_name);

        Livewire::actingAs(User::factory()->approver()->create())->test(Approvals::class)->call('approve', $document->id);
        $document->refresh();
        $this->assertSame('Policy.pdf', $document->original_name);

        // The old version still opens as what it is, but can't be brought back.
        $old = $document->versions()->sole();
        $response = $this->actingAs($this->owner)->get(route('documents.versions.download', [$document, $old]))->assertOk();
        $this->assertStringContainsString('Policy.txt', $response->headers->get('Content-Disposition'));
        $this->assertSame('old wording', $response->streamedContent());
        $this->assertStringStartsWith('text/plain', $this->get(route('documents.versions.preview', [$document, $old]))->assertOk()->headers->get('Content-Type'));
        $this->drive()->call('restoreVersion', $document->id, $old->id)->assertNotFound();
    }

    public function test_previews_and_downloads_say_who_took_them_and_leave_the_stored_file_alone(): void
    {
        $this->travelTo('2026-12-24 09:00');
        $document = $this->document();

        $download = $this->actingAs($this->owner)->get(route('documents.download', $document))->assertOk();
        $contents = $download->streamedContent();
        $this->assertWatermarked($contents, 'UNCONTROLLED COPY', 'Uncontrolled copy - downloaded by Ali Hassan, 24 Dec 2026');
        $this->assertSame((string) strlen($contents), $download->headers->get('Content-Length'));
        $this->assertSame('attachment; filename=Policy.pdf', $download->headers->get('Content-Disposition'));

        $preview = $this->get(route('documents.preview', $document))->assertOk();
        $this->assertWatermarked($preview->streamedContent(), 'viewed by Ali Hassan');
        $this->assertStringStartsWith('inline', $preview->headers->get('Content-Disposition'));

        $this->assertSame($this->pdf('Policy wording'), Storage::disk('local')->get('documents/v1.pdf'));
    }

    public function test_a_name_the_watermark_cannot_show_is_replaced_by_the_email(): void
    {
        $this->owner->update(['name' => '陳大文', 'email' => 'chen@example.com']);

        $this->assertWatermarked($this->actingAs($this->owner->fresh())->get(route('documents.download', $this->document()))->streamedContent(), 'downloaded by chen@example.com');
    }

    public function test_unapproved_and_replaced_versions_are_marked_as_that(): void
    {
        $document = $this->document(['status' => Document::STATUS_PENDING]);
        $this->assertWatermarked($this->actingAs($this->owner)->get(route('documents.preview', $document))->streamedContent(), 'NOT APPROVED');

        $document->update(['status' => Document::STATUS_APPROVED, 'current_version' => 2]);
        $old = $document->versions()->create(['version_number' => 1, 'path' => 'documents/v1.pdf', 'mime_type' => 'application/pdf', 'size' => 1, 'status' => 'approved', 'uploaded_by' => $this->owner->id]);
        $this->assertWatermarked($this->get(route('documents.versions.download', [$document, $old]))->streamedContent(), 'SUPERSEDED');
    }

    public function test_share_links_and_zips_are_watermarked_too(): void
    {
        $document = $this->document();
        $admin = User::factory()->admin()->create(['name' => 'Adam Admin']);
        $link = new ShareLink(['document_id' => $document->id, 'created_by' => $admin->id, 'visibility' => 'public']);
        $link->setPassword('secret-password');
        $link->save();

        $this->post(route('share.unlock', $link->token), ['password' => 'secret-password']);
        $this->assertWatermarked($this->get(route('share.download', $link->token))->assertOk()->streamedContent(), 'downloaded by a guest, shared by Adam Admin');

        $folderLink = new ShareLink(['folder_id' => $this->sharedFolder()->id, 'created_by' => $admin->id, 'visibility' => 'public']);
        $folderLink->setPassword('secret-password');
        $folderLink->save();
        $this->post(route('share.unlock', $folderLink->token), ['password' => 'secret-password']);

        $zip = new ZipArchive;
        $zip->open($this->get(route('share.download', $folderLink->token))->assertOk()->baseResponse->getFile()->getPathname());
        $this->assertWatermarked($zip->getFromName('Shared folder/Policy.pdf'), 'a guest, shared by Adam Admin');
        $zip->close();

        $this->assertSame([], glob(storage_path('app/tmp/*.pdf')), 'The copies made for the zip are removed.');
    }

    public function test_a_pdf_that_cannot_be_read_is_still_sent(): void
    {
        $document = $this->document();
        Storage::disk('local')->put('documents/v1.pdf', '%PDF-1.4 damaged');

        $this->assertSame('%PDF-1.4 damaged', $this->actingAs($this->owner)->get(route('documents.download', $document))->assertOk()->streamedContent());
    }

    #[DataProvider('rotations')]
    public function test_the_watermark_is_upright_on_rotated_pages(int $rotation, string $matrix): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        // Same length, so the positions in the file stay right.
        file_put_contents($path, str_replace('/Type /Page /Parent 2 0 R', str_pad("/Rotate {$rotation} /Parent 2 0 R", 25), $this->pdf('x')));

        try {
            $this->assertStringContainsString("\n{$matrix} cm\n", app(PdfStamper::class)->stamp($path, 'A', 'b'));
        } finally {
            unlink($path);
        }
    }

    public static function rotations(): array
    {
        return [[90, '0 1 -1 0 612 0'], [180, '-1 0 0 -1 612 792'], [270, '0 -1 1 0 0 792']];
    }
}
