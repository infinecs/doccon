<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\Concerns\MakesPdfs;
use Tests\TestCase;

class FullTextSearchTest extends TestCase
{
    use EveryoneSharesATeam, MakesPdfs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        Storage::fake('local');
    }

    public function test_uploading_a_file_indexes_its_content_for_search(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('minutes.pdf', $this->pdf('Q3 budget review', 'Attendees: Alice, Bob'));

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $this->assertStringContainsString('Q3 budget review', $document->content);
    }

    public function test_searching_finds_a_document_whose_content_matches_but_whose_filename_does_not(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'original_name' => 'minutes.txt',
            'content' => "Q3 budget review\nAttendees: Alice, Bob",
            'status' => Document::STATUS_APPROVED,
        ]);
        Document::factory()->for($user)->create([
            'original_name' => 'unrelated.txt',
            'content' => 'Nothing to see here.',
            'status' => Document::STATUS_APPROVED,
        ]);

        $component = Livewire::actingAs($user)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->set('search', 'budget review');

        $keys = collect($component->get('items'))->pluck('key');
        $this->assertTrue($keys->contains('document-'.$document->id));
        $this->assertCount(1, $keys);
    }

    public function test_search_results_flag_matches_found_only_in_content_not_in_the_filename(): void
    {
        $user = User::factory()->create();
        $matchesFilename = Document::factory()->for($user)->create([
            'original_name' => 'budget-report.txt',
            'content' => 'Nothing relevant here.',
            'status' => Document::STATUS_APPROVED,
        ]);
        $matchesContentOnly = Document::factory()->for($user)->create([
            'original_name' => 'minutes.txt',
            'content' => 'We discussed the budget at length.',
            'status' => Document::STATUS_APPROVED,
        ]);

        $component = Livewire::actingAs($user)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->set('search', 'budget');

        $items = collect($component->get('items'))->keyBy('key');
        $this->assertFalse($items['document-'.$matchesFilename->id]['matched_in_content']);
        $this->assertTrue($items['document-'.$matchesContentOnly->id]['matched_in_content']);
    }

    public function test_uploading_a_new_version_reindexes_the_content(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        $original = UploadedFile::fake()->createWithContent('notes.pdf', $this->pdf('Draft version, ignore.'));

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$original])
            ->call('uploadFiles');

        $newVersion = UploadedFile::fake()->createWithContent('notes.pdf', $this->pdf('Final approved wording.'));

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$newVersion])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $this->assertSame('Final approved wording.', $document->content);
    }

    public function test_content_search_still_respects_folder_access(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $restricted = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $restricted->id, 'user_id' => $owner->id, 'access' => 'viewer']);

        Document::factory()->for($owner)->create([
            'folder_id' => $restricted->id,
            'original_name' => 'secret.txt',
            'content' => 'Classified budget figures.',
            'status' => Document::STATUS_APPROVED,
        ]);

        $component = Livewire::actingAs($stranger)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->set('search', 'Classified budget');

        $this->assertCount(0, $component->get('items'));
    }

    public function test_the_backfill_command_indexes_existing_documents_with_no_content(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/notes.txt', 'Backfilled content here.');
        $document = Document::factory()->for($user)->create([
            'path' => 'documents/notes.txt',
            'mime_type' => 'text/plain',
            'original_name' => 'notes.txt',
            'content' => null,
        ]);
        $pdf = Document::factory()->for($user)->create([
            'mime_type' => 'application/pdf',
            'original_name' => 'report.pdf',
            'content' => null,
        ]);

        $this->artisan('app:index-document-content')->assertSuccessful();

        $this->assertSame('Backfilled content here.', $document->fresh()->content);
        $this->assertNull($pdf->fresh()->content);
    }
}
