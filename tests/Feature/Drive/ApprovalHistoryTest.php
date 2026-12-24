<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Models\Document;
use App\Models\DocumentReview;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class ApprovalHistoryTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_approving_a_document_logs_a_history_entry(): void
    {
        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        $document = Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'status' => Document::STATUS_PENDING, 'original_name' => 'report.pdf']);

        Livewire::actingAs($manager)->test(Approvals::class)->call('approve', $document->id);

        $this->assertDatabaseHas('document_reviews', [
            'document_id' => $document->id,
            'document_name' => 'report.pdf',
            'folder_id' => $folder->id,
            'uploaded_by' => $owner->id,
            'decision' => DocumentReview::DECISION_APPROVED,
            'reviewer_id' => $manager->id,
        ]);
    }

    public function test_rejecting_a_document_logs_the_reason(): void
    {
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('startReject', $document->id)
            ->set('rejectionReason', 'Wrong format')
            ->call('reject');

        $this->assertDatabaseHas('document_reviews', [
            'document_id' => $document->id,
            'decision' => DocumentReview::DECISION_REJECTED,
            'reason' => 'Wrong format',
            'reviewer_id' => $manager->id,
        ]);
    }

    public function test_bulk_approve_and_reject_each_log_their_own_history_entry(): void
    {
        $manager = User::factory()->approver()->create();
        $toApprove = Document::factory()->count(2)->create(['status' => Document::STATUS_PENDING]);
        $toReject = Document::factory()->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('selected', $toApprove->pluck('id')->all())
            ->call('bulkApprove');

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('selected', [$toReject->id])
            ->call('startBulkReject')
            ->set('bulkRejectionReason', 'Duplicate')
            ->call('bulkReject');

        $this->assertSame(2, DocumentReview::where('decision', DocumentReview::DECISION_APPROVED)->count());
        $this->assertSame(1, DocumentReview::where('decision', DocumentReview::DECISION_REJECTED)->count());
    }

    public function test_history_only_shows_reviews_for_folders_the_viewer_can_approve(): void
    {
        $owner = User::factory()->create();
        $restrictedApprover = User::factory()->approver()->create();
        $otherManager = User::factory()->approver()->create();

        $restrictedFolder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $restrictedFolder->id, 'user_id' => $restrictedApprover->id, 'access' => 'approver']);

        DocumentReview::create([
            'document_name' => 'secret.pdf',
            'folder_id' => $restrictedFolder->id,
            'uploaded_by' => $owner->id,
            'decision' => DocumentReview::DECISION_APPROVED,
            'reviewer_id' => $restrictedApprover->id,
        ]);

        $component = Livewire::actingAs($otherManager)->test(Approvals::class);
        $this->assertCount(0, $component->get('history'));

        $component2 = Livewire::actingAs($restrictedApprover)->test(Approvals::class);
        $this->assertCount(1, $component2->get('history'));
    }

    public function test_the_history_tab_can_be_filtered_by_decision(): void
    {
        $manager = User::factory()->approver()->create();
        DocumentReview::create(['folder_id' => $this->sharedFolder()->id, 'document_name' => 'a.pdf', 'decision' => DocumentReview::DECISION_APPROVED, 'reviewer_id' => $manager->id]);
        DocumentReview::create(['folder_id' => $this->sharedFolder()->id, 'document_name' => 'b.pdf', 'decision' => DocumentReview::DECISION_REJECTED, 'reviewer_id' => $manager->id]);

        $component = Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('filterDecision', 'rejected');

        $names = collect($component->get('history'))->pluck('document_name');
        $this->assertSame(['b.pdf'], $names->all());
    }

    public function test_the_pending_queue_can_be_filtered_by_folder_and_uploader(): void
    {
        $manager = User::factory()->approver()->create();
        $uploaderA = User::factory()->create();
        $uploaderB = User::factory()->create();
        $folderA = Folder::factory()->create(['name' => 'Folder A']);
        $folderB = Folder::factory()->create(['name' => 'Folder B']);

        $docA = Document::factory()->for($uploaderA)->create(['folder_id' => $folderA->id, 'status' => Document::STATUS_PENDING]);
        $docB = Document::factory()->for($uploaderB)->create(['folder_id' => $folderB->id, 'status' => Document::STATUS_PENDING]);

        $component = Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('filterFolderId', (string) $folderA->id);

        $ids = collect($component->get('pending'))->pluck('id');
        $this->assertTrue($ids->contains($docA->id));
        $this->assertFalse($ids->contains($docB->id));

        // Filter dropdown options stay based on the full eligible set, not the filtered one.
        $folderOptions = collect($component->get('pendingFilterFolders'))->pluck('id');
        $this->assertTrue($folderOptions->contains($folderB->id));
    }

    public function test_pending_queue_sort_direction_can_be_toggled(): void
    {
        $manager = User::factory()->approver()->create();
        $older = Document::factory()->create(['status' => Document::STATUS_PENDING, 'created_at' => now()->subDays(2)]);
        $newer = Document::factory()->create(['status' => Document::STATUS_PENDING, 'created_at' => now()->subHour()]);

        $ascComponent = Livewire::actingAs($manager)->test(Approvals::class);
        $ascIds = collect($ascComponent->get('pending'))->pluck('id')->all();
        $this->assertSame([$older->id, $newer->id], $ascIds);

        $descComponent = Livewire::actingAs($manager)->test(Approvals::class)->set('sortDirection', 'desc');
        $descIds = collect($descComponent->get('pending'))->pluck('id')->all();
        $this->assertSame([$newer->id, $older->id], $descIds);
    }

    public function test_a_document_pending_past_the_aging_threshold_is_flagged(): void
    {
        $manager = User::factory()->approver()->create();
        $aging = Document::factory()->create(['status' => Document::STATUS_PENDING, 'created_at' => now()->subHours(72)]);
        $fresh = Document::factory()->create(['status' => Document::STATUS_PENDING, 'created_at' => now()->subHour()]);

        $response = $this->actingAs($manager)->get(route('drive.approvals'));

        $response->assertSee('Aging');
        $this->assertTrue($aging->created_at->diffInHours(now()) >= Approvals::AGING_HOURS);
        $this->assertFalse($fresh->created_at->diffInHours(now()) >= Approvals::AGING_HOURS);
    }

    public function test_switching_tabs_resets_active_filters(): void
    {
        $manager = User::factory()->approver()->create();

        $component = Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('filterFolderId', '5')
            ->call('switchTab', 'history');

        $component->assertSet('tab', 'history');
        $component->assertSet('filterFolderId', '');
    }

    public function test_exporting_history_csv_downloads_a_file(): void
    {
        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING, 'original_name' => 'report.pdf']);

        Livewire::actingAs($manager)->test(Approvals::class)->call('approve', $document->id);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('exportHistoryCsv')
            ->assertFileDownloaded();
    }
}
