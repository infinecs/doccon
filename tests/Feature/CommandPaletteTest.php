<?php

namespace Tests\Feature;

use App\Livewire\CommandPalette;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class CommandPaletteTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_an_empty_query_returns_no_results(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(CommandPalette::class);

        $this->assertCount(0, $component->get('matchingPages'));
        $this->assertCount(0, $component->get('matchingFolders'));
        $this->assertCount(0, $component->get('matchingDocuments'));
    }

    public function test_typing_matches_pages_by_label(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(CommandPalette::class)->set('query', 'tea');

        $labels = collect($component->get('matchingPages'))->pluck('label');
        $this->assertTrue($labels->contains('Teams'));
    }

    public function test_approvals_page_only_matches_for_users_who_can_approve(): void
    {
        $staff = User::factory()->create();
        $manager = User::factory()->approver()->create();

        $staffLabels = collect(Livewire::actingAs($staff)->test(CommandPalette::class)->set('query', 'appro')->get('matchingPages'))->pluck('label');
        $managerLabels = collect(Livewire::actingAs($manager)->test(CommandPalette::class)->set('query', 'appro')->get('matchingPages'))->pluck('label');

        $this->assertFalse($staffLabels->contains('Approvals'));
        $this->assertTrue($managerLabels->contains('Approvals'));
    }

    public function test_typing_matches_folders_and_documents_the_user_can_access(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create(['name' => 'Quarterly Reports']);
        $document = Document::factory()->for($user)->for($folder)->create(['original_name' => 'quarterly-summary.pdf', 'status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($user)->test(CommandPalette::class)->set('query', 'quarterly');

        $this->assertTrue($component->get('matchingFolders')->pluck('name')->contains('Quarterly Reports'));
        $this->assertTrue($component->get('matchingDocuments')->pluck('original_name')->contains('quarterly-summary.pdf'));
    }

    public function test_results_exclude_folders_and_documents_the_user_cannot_access(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $restricted = Folder::factory()->for($owner)->create(['name' => 'Confidential Budget']);
        FolderPermission::create(['folder_id' => $restricted->id, 'user_id' => $owner->id, 'access' => 'viewer']);
        $document = Document::factory()->for($owner)->for($restricted)->create(['original_name' => 'budget-secret.pdf', 'status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($stranger)->test(CommandPalette::class)->set('query', 'budget');

        $this->assertFalse($component->get('matchingFolders')->pluck('name')->contains('Confidential Budget'));
        $this->assertFalse($component->get('matchingDocuments')->pluck('original_name')->contains('budget-secret.pdf'));
    }

    public function test_close_resets_the_query(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(CommandPalette::class)
            ->set('query', 'something')
            ->call('close')
            ->assertSet('query', '');
    }
}
