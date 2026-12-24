<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class ResubmitForReviewTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_the_owner_can_resubmit_a_rejected_document(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($owner)->create([
            'status' => Document::STATUS_REJECTED,
            'approved_by' => $manager->id,
            'approved_at' => now(),
            'rejection_reason' => 'Wrong format',
        ]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('resubmitForReview', $document->id)
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame(Document::STATUS_PENDING, $document->status);
        $this->assertNull($document->approved_by);
        $this->assertNull($document->approved_at);
        $this->assertNull($document->rejection_reason);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'action' => DocumentActivity::ACTION_RESUBMITTED,
            'user_id' => $owner->id,
        ]);

        Notification::assertSentTo($manager, DocumentPendingApproval::class);
    }

    public function test_a_stranger_cannot_resubmit_someone_elses_document(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_REJECTED]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('resubmitForReview', $document->id)
            ->assertForbidden();

        $this->assertSame(Document::STATUS_REJECTED, $document->fresh()->status);
    }

    public function test_an_admin_can_resubmit_on_behalf_of_the_owner(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_REJECTED]);

        Livewire::actingAs($admin)
            ->test(DriveIndex::class)
            ->call('resubmitForReview', $document->id)
            ->assertHasNoErrors();

        $this->assertSame(Document::STATUS_PENDING, $document->fresh()->status);
    }

    public function test_resubmitting_a_non_rejected_document_fails(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('resubmitForReview', $document->id)
            ->assertNotFound();

        $this->assertSame(Document::STATUS_APPROVED, $document->fresh()->status);
    }

    public function test_a_superadmins_resubmission_is_auto_approved(): void
    {
        Notification::fake();

        $superadmin = User::factory()->superadmin()->create();
        $document = Document::factory()->for($superadmin)->create(['status' => Document::STATUS_REJECTED]);

        Livewire::actingAs($superadmin)
            ->test(DriveIndex::class)
            ->call('resubmitForReview', $document->id)
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame(Document::STATUS_APPROVED, $document->status);
        $this->assertNotNull($document->approved_at);
        Notification::assertNothingSent();
    }
}
