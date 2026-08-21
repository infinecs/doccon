<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Models\ApprovalDelegation;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApprovalDelegationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_can_delegate_approval_authority_to_another_user(): void
    {
        $manager = User::factory()->manager()->create();
        $staff = User::factory()->staff()->create();

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('delegateUserId', (string) $staff->id)
            ->call('setDelegate')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('approval_delegations', [
            'delegator_id' => $manager->id,
            'delegate_id' => $staff->id,
        ]);
    }

    public function test_a_delegate_gains_canapprove_and_can_see_the_approvals_page(): void
    {
        $manager = User::factory()->manager()->create();
        $staff = User::factory()->staff()->create();
        ApprovalDelegation::create(['delegator_id' => $manager->id, 'delegate_id' => $staff->id]);

        $this->assertTrue($staff->fresh()->canApprove());
        Livewire::actingAs($staff)->test(Approvals::class)->assertOk();
    }

    public function test_a_delegate_can_approve_a_root_level_pending_document(): void
    {
        $manager = User::factory()->manager()->create();
        $staff = User::factory()->staff()->create();
        $uploader = User::factory()->create();
        ApprovalDelegation::create(['delegator_id' => $manager->id, 'delegate_id' => $staff->id]);
        $document = Document::factory()->for($uploader)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($staff)->test(Approvals::class)->call('approve', $document->id)->assertHasNoErrors();

        $this->assertSame(Document::STATUS_APPROVED, $document->fresh()->status);
    }

    public function test_a_delegate_inherits_a_folder_specific_approver_grant(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $delegate = User::factory()->staff()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $manager->id, 'access' => 'approver']);
        ApprovalDelegation::create(['delegator_id' => $manager->id, 'delegate_id' => $delegate->id]);

        $document = Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'status' => Document::STATUS_PENDING]);

        Livewire::actingAs($delegate)->test(Approvals::class)->call('approve', $document->id)->assertHasNoErrors();

        $this->assertSame(Document::STATUS_APPROVED, $document->fresh()->status);
    }

    public function test_an_expired_delegation_does_not_grant_approval_access(): void
    {
        $manager = User::factory()->manager()->create();
        $staff = User::factory()->staff()->create();
        $delegation = ApprovalDelegation::create(['delegator_id' => $manager->id, 'delegate_id' => $staff->id]);
        $delegation->forceFill(['expires_at' => now()->subDay()])->save();

        $this->assertFalse($staff->fresh()->canApprove());
    }

    public function test_revoking_a_delegation_removes_access(): void
    {
        $manager = User::factory()->manager()->create();
        $staff = User::factory()->staff()->create();
        ApprovalDelegation::create(['delegator_id' => $manager->id, 'delegate_id' => $staff->id]);

        Livewire::actingAs($manager)->test(Approvals::class)->call('revokeDelegate');

        $this->assertDatabaseCount('approval_delegations', 0);
        $this->assertFalse($staff->fresh()->canApprove());
    }

    public function test_a_manager_cannot_delegate_to_themselves(): void
    {
        $manager = User::factory()->manager()->create();

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('delegateUserId', (string) $manager->id)
            ->call('setDelegate')
            ->assertHasErrors('delegateUserId');

        $this->assertDatabaseCount('approval_delegations', 0);
    }

    public function test_setting_a_new_delegate_replaces_the_previous_one(): void
    {
        $manager = User::factory()->manager()->create();
        $first = User::factory()->staff()->create();
        $second = User::factory()->staff()->create();
        ApprovalDelegation::create(['delegator_id' => $manager->id, 'delegate_id' => $first->id]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->set('delegateUserId', (string) $second->id)
            ->call('setDelegate')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('approval_delegations', 1);
        $this->assertDatabaseHas('approval_delegations', ['delegator_id' => $manager->id, 'delegate_id' => $second->id]);
    }
}
