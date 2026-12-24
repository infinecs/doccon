<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class ReadReceiptsTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_opening_the_in_app_preview_records_a_viewed_access(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($viewer)
            ->test(DriveIndex::class)
            ->call('openPreview', $document->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('document_accesses', [
            'document_id' => $document->id,
            'user_id' => $viewer->id,
            'action' => DocumentAccess::ACTION_VIEWED,
        ]);
    }

    public function test_downloading_a_document_records_a_downloaded_access(): void
    {
        $owner = User::factory()->create();
        $downloader = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put($document->path, 'contents');

        $this->actingAs($downloader)->get(route('documents.download', $document))->assertOk();

        $this->assertDatabaseHas('document_accesses', [
            'document_id' => $document->id,
            'user_id' => $downloader->id,
            'action' => DocumentAccess::ACTION_DOWNLOADED,
        ]);
    }

    public function test_the_owner_can_see_read_receipts_for_their_document(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);
        DocumentAccess::create([
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'user_id' => $viewer->id,
            'action' => DocumentAccess::ACTION_VIEWED,
        ]);

        $component = Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openAccessHistory', $document->id)
            ->assertHasNoErrors();

        $names = $component->get('accessHistoryList')->pluck('user.name');
        $this->assertTrue($names->contains($viewer->name));
    }

    public function test_a_non_owner_cannot_see_read_receipts(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('openAccessHistory', $document->id)
            ->assertForbidden();
    }
}
