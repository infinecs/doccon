<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class DuplicateDetectionTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_uploading_a_file_records_its_content_hash(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('alpha.pdf', '%PDF-1.4 identical bytes')])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $this->assertSame(hash('sha256', '%PDF-1.4 identical bytes'), $document->content_hash);
    }

    public function test_uploading_identical_content_to_a_visible_document_warns_the_uploader(): void
    {
        $user = User::factory()->create();
        $folderA = Folder::factory()->for($user)->create();
        $folderB = Folder::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folderA->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('original.pdf', '%PDF-1.4 identical bytes')])
            ->call('uploadFiles');

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folderB->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('copy.pdf', '%PDF-1.4 identical bytes')])
            ->call('uploadFiles');

        $warnings = $component->get('uploadWarnings');
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('copy.pdf', $warnings[0]);
        $this->assertStringContainsString('original.pdf', $warnings[0]);
    }

    public function test_uploading_unique_content_produces_no_warning(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('unique.pdf', '%PDF-1.4 nothing else matches this')])
            ->call('uploadFiles');

        $this->assertCount(0, $component->get('uploadWarnings'));
    }

    public function test_a_duplicate_the_uploader_cannot_see_does_not_trigger_a_warning(): void
    {
        $stranger = User::factory()->create();
        $uploader = User::factory()->create();
        $folder = Folder::factory()->for($stranger)->create();

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('private.pdf', '%PDF-1.4 identical bytes')])
            ->call('uploadFiles');

        // The stranger's document is still pending, so the uploader (no access to that folder) can't see it.
        $component = Livewire::actingAs($uploader)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('mine.pdf', '%PDF-1.4 identical bytes')])
            ->call('uploadFiles');

        $this->assertCount(0, $component->get('uploadWarnings'));
    }

    public function test_dismissing_warnings_clears_them(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('a.pdf', '%PDF-1.4 same bytes')])
            ->call('uploadFiles');

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [UploadedFile::fake()->createWithContent('b.pdf', '%PDF-1.4 same bytes')])
            ->call('uploadFiles');

        $component->assertCount('uploadWarnings', 1);
        $component->call('dismissUploadWarnings')->assertCount('uploadWarnings', 0);
    }
}
