<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;
use ZipArchive;

class DocumentPreviewTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_images_and_pdfs_are_previewable_but_other_types_are_not(): void
    {
        $image = Document::factory()->make(['mime_type' => 'image/png']);
        $pdf = Document::factory()->make(['mime_type' => 'application/pdf']);
        $zip = Document::factory()->make(['mime_type' => 'application/zip']);
        $unknown = Document::factory()->make(['mime_type' => null]);

        $this->assertTrue($image->isPreviewable());
        $this->assertTrue($pdf->isPreviewable());
        $this->assertFalse($zip->isPreviewable());
        $this->assertFalse($unknown->isPreviewable());
    }

    public function test_text_files_are_previewable_by_mime_type_or_extension(): void
    {
        $plainText = Document::factory()->make(['mime_type' => 'text/plain', 'original_name' => 'notes.txt']);
        $csvByExtension = Document::factory()->make(['mime_type' => 'application/octet-stream', 'original_name' => 'data.csv']);
        $unrelated = Document::factory()->make(['mime_type' => 'application/octet-stream', 'original_name' => 'binary.dat']);

        $this->assertSame('text', $plainText->previewKind());
        $this->assertSame('text', $csvByExtension->previewKind());
        $this->assertNull($unrelated->previewKind());
    }

    public function test_docx_files_are_previewable_by_mime_type_or_extension(): void
    {
        $byMime = Document::factory()->make(['mime_type' => Document::MIME_DOCX, 'original_name' => 'contract']);
        $byExtension = Document::factory()->make(['mime_type' => 'application/octet-stream', 'original_name' => 'contract.docx']);

        $this->assertSame('docx', $byMime->previewKind());
        $this->assertSame('docx', $byExtension->previewKind());
    }

    public function test_a_text_files_content_can_be_read_for_preview(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/notes.txt', "Line one\nLine two");
        $document = Document::factory()->for($user)->create([
            'path' => 'documents/notes.txt',
            'mime_type' => 'text/plain',
            'original_name' => 'notes.txt',
        ]);

        $this->assertSame("Line one\nLine two", $document->previewText());
    }

    public function test_a_docx_files_text_can_be_extracted_for_preview(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'path' => 'documents/contract.docx',
            'mime_type' => Document::MIME_DOCX,
            'original_name' => 'contract.docx',
        ]);

        Storage::disk('local')->put($document->path, '');
        $realPath = Storage::disk('local')->path($document->path);
        $zip = new ZipArchive;
        $zip->open($realPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body>'
            .'<w:p><w:r><w:t>Hello there.</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Second paragraph.</w:t></w:r></w:p>'
            .'</w:body></w:document>');
        $zip->close();

        $text = $document->previewText();

        $this->assertStringContainsString('Hello there.', $text);
        $this->assertStringContainsString('Second paragraph.', $text);
    }

    public function test_a_docx_file_can_be_previewed_through_the_component(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'path' => 'documents/contract.docx',
            'mime_type' => Document::MIME_DOCX,
            'original_name' => 'contract.docx',
        ]);

        Storage::disk('local')->put($document->path, '');
        $realPath = Storage::disk('local')->path($document->path);
        $zip = new ZipArchive;
        $zip->open($realPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>Signed by both parties.</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->call('openPreview', $document->id)
            ->assertSee('Signed by both parties.');
    }

    public function test_the_raw_preview_route_refuses_docx_since_browsers_cannot_render_it(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/contract.docx', 'not a real docx');
        $document = Document::factory()->for($user)->create([
            'path' => 'documents/contract.docx',
            'mime_type' => Document::MIME_DOCX,
            'original_name' => 'contract.docx',
        ]);

        $this->actingAs($user)->get(route('documents.preview', $document))->assertNotFound();
    }

    public function test_a_user_with_view_access_can_preview_a_pdf_inline(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/report.pdf', 'contents');
        $document = Document::factory()->for($user)->create([
            'path' => 'documents/report.pdf',
            'mime_type' => 'application/pdf',
            'status' => Document::STATUS_APPROVED,
        ]);

        $response = $this->actingAs($user)->get(route('documents.preview', $document));

        $response->assertOk();
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
    }

    public function test_a_user_without_view_access_cannot_preview_a_document(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $stranger->id, 'access' => 'viewer']);
        $restrictedFolder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $restrictedFolder->id, 'user_id' => $owner->id, 'access' => 'viewer']);

        Storage::disk('local')->put('documents/secret.png', 'contents');
        $document = Document::factory()->for($owner)->create([
            'folder_id' => $restrictedFolder->id,
            'path' => 'documents/secret.png',
            'mime_type' => 'image/png',
            'status' => Document::STATUS_APPROVED,
        ]);

        $this->actingAs($stranger)->get(route('documents.preview', $document))->assertForbidden();
    }

    public function test_previewing_a_non_previewable_file_returns_404(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/archive.zip', 'contents');
        $document = Document::factory()->for($user)->create([
            'path' => 'documents/archive.zip',
            'mime_type' => 'application/zip',
        ]);

        $this->actingAs($user)->get(route('documents.preview', $document))->assertNotFound();
    }

    public function test_the_drive_component_can_open_and_close_the_preview_modal(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['mime_type' => 'image/png']);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->call('openPreview', $document->id);

        $this->assertSame($document->id, $component->get('previewDocumentId'));

        $component->call('closePreview');
        $this->assertNull($component->get('previewDocumentId'));
    }

    public function test_opening_a_preview_closes_the_version_history_modal(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['mime_type' => 'image/png']);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->call('openVersionHistory', $document->id)
            ->call('openPreview', $document->id);

        $this->assertNull($component->get('versionHistoryId'));
        $this->assertSame($document->id, $component->get('previewDocumentId'));
    }

    public function test_a_specific_version_can_be_previewed_inline(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/v1.png', 'old contents');
        $document = Document::factory()->for($user)->create(['mime_type' => 'image/png']);
        $version = $document->versions()->create([
            'version_number' => 1,
            'path' => 'documents/v1.png',
            'mime_type' => 'image/png',
            'size' => 12,
            'uploaded_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('documents.versions.preview', [$document, $version]));

        $response->assertOk();
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
    }
}
