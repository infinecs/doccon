<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\DocumentActivity;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_renders_for_an_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Dashboard');
    }

    public function test_storage_and_document_counts_are_scoped_to_the_users_own_files(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();

        Document::factory()->for($user)->create(['size' => 1000]);
        Document::factory()->for($user)->create(['size' => 2000]);
        Document::factory()->for($stranger)->create(['size' => 5000]);

        $component = Livewire::actingAs($user)->test(Dashboard::class);

        $this->assertSame(3000, $component->get('stats')['storage_bytes']);
        $this->assertSame(2, $component->get('stats')['document_count']);
    }

    public function test_admin_sees_storage_and_document_counts_across_everyone(): void
    {
        $admin = User::factory()->admin()->create();
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        Document::factory()->for($userA)->create(['size' => 1000]);
        Document::factory()->for($userB)->create(['size' => 4000]);

        $component = Livewire::actingAs($admin)->test(Dashboard::class);

        $this->assertSame(5000, $component->get('stats')['storage_bytes']);
        $this->assertSame(2, $component->get('stats')['document_count']);
    }

    public function test_my_pending_uploads_only_counts_the_users_own_pending_documents(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['status' => Document::STATUS_PENDING]);
        Document::factory()->for($user)->create(['status' => Document::STATUS_APPROVED]);
        Document::factory()->create(['status' => Document::STATUS_PENDING]);

        $component = Livewire::actingAs($user)->test(Dashboard::class);

        $this->assertSame(1, $component->get('stats')['my_pending']);
    }

    public function test_awaiting_review_is_zero_for_non_managers_and_counts_correctly_for_managers(): void
    {
        $staff = User::factory()->staff()->create();
        $manager = User::factory()->manager()->create();
        Document::factory()->create(['status' => Document::STATUS_PENDING]);
        Document::factory()->for($manager)->create(['status' => Document::STATUS_PENDING]);

        $staffComponent = Livewire::actingAs($staff)->test(Dashboard::class);
        $this->assertSame(0, $staffComponent->get('stats')['awaiting_review']);

        $managerComponent = Livewire::actingAs($manager)->test(Dashboard::class);
        $this->assertSame(1, $managerComponent->get('stats')['awaiting_review']);
    }

    public function test_recent_activity_excludes_folders_the_user_cannot_access(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $restricted = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $restricted->id, 'user_id' => $owner->id, 'access' => 'viewer']);

        DocumentActivity::create([
            'folder_id' => $restricted->id,
            'document_name' => 'secret.pdf',
            'action' => DocumentActivity::ACTION_UPLOADED,
            'user_id' => $owner->id,
        ]);
        DocumentActivity::create([
            'folder_id' => null,
            'document_name' => 'public.pdf',
            'action' => DocumentActivity::ACTION_UPLOADED,
            'user_id' => $owner->id,
        ]);

        $component = Livewire::actingAs($stranger)->test(Dashboard::class);
        $names = collect($component->get('recentActivity'))->pluck('document_name');

        $this->assertFalse($names->contains('secret.pdf'));
        $this->assertTrue($names->contains('public.pdf'));
    }

    public function test_recently_viewed_shows_the_users_own_access_history_newest_first_deduped(): void
    {
        $user = User::factory()->create();
        $documentA = Document::factory()->for($user)->create(['original_name' => 'a.pdf']);
        $documentB = Document::factory()->for($user)->create(['original_name' => 'b.pdf']);

        $old = DocumentAccess::create(['document_id' => $documentA->id, 'document_name' => 'a.pdf', 'user_id' => $user->id, 'action' => DocumentAccess::ACTION_VIEWED]);
        $old->forceFill(['created_at' => now()->subHour()])->save();

        $recentA = DocumentAccess::create(['document_id' => $documentA->id, 'document_name' => 'a.pdf', 'user_id' => $user->id, 'action' => DocumentAccess::ACTION_DOWNLOADED]);
        $recentA->forceFill(['created_at' => now()->subMinute()])->save();

        $recentB = DocumentAccess::create(['document_id' => $documentB->id, 'document_name' => 'b.pdf', 'user_id' => $user->id, 'action' => DocumentAccess::ACTION_VIEWED]);
        $recentB->forceFill(['created_at' => now()])->save();

        $component = Livewire::actingAs($user)->test(Dashboard::class);
        $names = $component->get('recentlyViewed')->map(fn (DocumentAccess $access) => $access->document->original_name);

        $this->assertSame(['b.pdf', 'a.pdf'], $names->values()->all());
    }

    public function test_recently_viewed_does_not_show_another_users_access_history(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        $document = Document::factory()->for($stranger)->create();

        DocumentAccess::create(['document_id' => $document->id, 'document_name' => $document->original_name, 'user_id' => $stranger->id, 'action' => DocumentAccess::ACTION_VIEWED]);

        $component = Livewire::actingAs($user)->test(Dashboard::class);

        $this->assertCount(0, $component->get('recentlyViewed'));
    }
}
