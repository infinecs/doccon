<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Models\Document;
use App\Models\User;
use App\Notifications\DocumentReviewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class BulkApprovalsTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_a_manager_can_bulk_approve_several_pending_documents(): void
    {
        Notification::fake();

        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();
        $documents = Document::factory()->for($owner)->count(3)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('selected', $documents->pluck('id')->all())
            ->call('bulkApprove')
            ->assertHasNoErrors()
            ->assertSet('selected', []);

        foreach ($documents as $document) {
            $this->assertSame(Document::STATUS_APPROVED, $document->fresh()->status);
            Notification::assertSentTo($owner, DocumentReviewed::class);
        }
    }

    public function test_bulk_approve_skips_the_managers_own_upload_without_failing(): void
    {
        $manager = User::factory()->approver()->create();
        $ownDocument = Document::factory()->for($manager)->create(['status' => Document::STATUS_PENDING]);
        $otherDocument = Document::factory()->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('selected', [$ownDocument->id, $otherDocument->id])
            ->call('bulkApprove')
            ->assertHasNoErrors();

        $this->assertSame(Document::STATUS_PENDING, $ownDocument->fresh()->status);
        $this->assertSame(Document::STATUS_APPROVED, $otherDocument->fresh()->status);
    }

    public function test_a_manager_can_bulk_reject_with_a_shared_reason(): void
    {
        Notification::fake();

        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();
        $documents = Document::factory()->for($owner)->count(2)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('selected', $documents->pluck('id')->all())
            ->call('startBulkReject')
            ->set('bulkRejectionReason', 'Bad scan quality')
            ->call('bulkReject')
            ->assertHasNoErrors()
            ->assertSet('showBulkRejectModal', false)
            ->assertSet('selected', []);

        foreach ($documents as $document) {
            $fresh = $document->fresh();
            $this->assertSame(Document::STATUS_REJECTED, $fresh->status);
            $this->assertSame('Bad scan quality', $fresh->rejection_reason);
        }
    }

    public function test_bulk_reject_requires_a_reason(): void
    {
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('selected', [$document->id])
            ->call('bulkReject')
            ->assertHasErrors('bulkRejectionReason');

        $this->assertSame(Document::STATUS_PENDING, $document->fresh()->status);
    }

    public function test_toggle_select_all_only_selects_documents_the_manager_can_act_on(): void
    {
        $manager = User::factory()->approver()->create();
        $ownDocument = Document::factory()->for($manager)->create(['status' => Document::STATUS_PENDING]);
        $otherDocument = Document::factory()->create(['status' => Document::STATUS_PENDING]);

        $component = Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('toggleSelectAll');

        $selected = $component->get('selected');
        $this->assertContains($otherDocument->id, $selected);
        $this->assertNotContains($ownDocument->id, $selected);
    }
}
