<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\Concerns\MakesPdfs;
use Tests\TestCase;

class PdfSearchTest extends TestCase
{
    use EveryoneSharesATeam, MakesPdfs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        Storage::fake('local');
    }

    public function test_an_uploaded_pdf_is_found_by_a_phrase_inside_it_even_across_lines(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('HR-014.pdf', $this->pdf('Staff may carry over annual', 'leave until March.'))])
            ->call('uploadFiles')
            ->assertHasNoErrors()
            ->set('search', 'annual leave')
            ->assertSee('HR-014.pdf')
            ->assertSee('Matched inside file')
            ->set('search', 'maternity')
            ->assertDontSee('HR-014.pdf');
    }

    public function test_a_new_version_replaces_the_text_that_is_searched(): void
    {
        $owner = User::factory()->superadmin()->create();
        $document = Document::factory()->for($owner)->create(['original_name' => 'HR-014.pdf', 'status' => Document::STATUS_APPROVED, 'content' => 'old wording']);

        Livewire::actingAs($owner)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openNewVersion', $document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('new.pdf', $this->pdf('Fresh wording')))
            ->call('saveNewVersion')
            ->assertHasNoErrors();

        $this->assertSame('Fresh wording', $document->fresh()->content);
    }

    public function test_the_command_indexes_existing_pdfs_and_does_not_keep_retrying_unreadable_ones(): void
    {
        Storage::disk('local')->put('documents/good.pdf', $this->pdf('Fire safety plan'));
        Storage::disk('local')->put('documents/bad.pdf', '%PDF-1.4 this is not really a PDF');
        $good = Document::factory()->create(['original_name' => 'good.pdf', 'path' => 'documents/good.pdf']);
        $bad = Document::factory()->create(['original_name' => 'bad.pdf', 'path' => 'documents/bad.pdf']);

        $this->artisan('app:index-document-content')->expectsOutputToContain('Indexed 1 of 2')->assertSuccessful();
        $this->assertSame('Fire safety plan', $good->fresh()->content);
        $this->assertNull($bad->fresh()->content);

        $this->artisan('app:index-document-content')->expectsOutputToContain('Indexed 0 of 0')->assertSuccessful();
        $this->artisan('app:index-document-content --retry')->expectsOutputToContain('Indexed 0 of 1')->assertSuccessful();
    }
}
