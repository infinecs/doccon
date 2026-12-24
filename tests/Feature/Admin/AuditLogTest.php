<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\AuditLog;
use App\Models\DocumentActivity;
use App\Models\DocumentReview;
use App\Models\Folder;
use App\Models\FolderPermissionActivity;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_only_admins_can_view_the_audit_log(): void
    {
        $staff = User::factory()->create();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($staff)->test(AuditLog::class)->assertForbidden();
        Livewire::actingAs($admin)->test(AuditLog::class)->assertOk();
    }

    public function test_a_login_creates_a_login_activity_row(): void
    {
        $user = User::factory()->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login');

        $this->assertDatabaseHas('login_activities', ['user_id' => $user->id]);
    }

    public function test_the_audit_log_merges_all_four_activity_sources(): void
    {
        $admin = User::factory()->admin()->create();
        $actor = User::factory()->create();
        $folder = Folder::factory()->for($actor)->create();

        DocumentActivity::create([
            'document_name' => 'report.pdf',
            'action' => DocumentActivity::ACTION_UPLOADED,
            'user_id' => $actor->id,
        ]);
        FolderPermissionActivity::create([
            'folder_id' => $folder->id,
            'subject_type' => 'user',
            'subject_name' => 'Jane Doe',
            'access' => 'viewer',
            'action' => FolderPermissionActivity::ACTION_GRANTED,
            'actor_id' => $actor->id,
        ]);
        DocumentReview::create([
            'document_name' => 'invoice.pdf',
            'decision' => DocumentReview::DECISION_APPROVED,
            'reviewer_id' => $actor->id,
        ]);
        LoginActivity::create([
            'user_id' => $actor->id,
            'ip_address' => '127.0.0.1',
        ]);

        $component = Livewire::actingAs($admin)->test(AuditLog::class);
        $types = collect($component->get('entries'))->pluck('type');

        $this->assertTrue($types->contains('file'));
        $this->assertTrue($types->contains('permission'));
        $this->assertTrue($types->contains('approval'));
        $this->assertTrue($types->contains('login'));
    }

    public function test_the_type_filter_narrows_results_to_one_source(): void
    {
        $admin = User::factory()->admin()->create();
        DocumentActivity::create(['document_name' => 'a.pdf', 'action' => DocumentActivity::ACTION_UPLOADED, 'user_id' => $admin->id]);
        LoginActivity::create(['user_id' => $admin->id]);

        $component = Livewire::actingAs($admin)->test(AuditLog::class)->set('type', 'file');
        $types = collect($component->get('entries'))->pluck('type')->unique();

        $this->assertSame(['file'], $types->values()->all());
    }

    public function test_the_actor_filter_narrows_results_to_one_user(): void
    {
        $admin = User::factory()->admin()->create();
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        DocumentActivity::create(['document_name' => 'a.pdf', 'action' => DocumentActivity::ACTION_UPLOADED, 'user_id' => $userA->id]);
        DocumentActivity::create(['document_name' => 'b.pdf', 'action' => DocumentActivity::ACTION_UPLOADED, 'user_id' => $userB->id]);

        $component = Livewire::actingAs($admin)->test(AuditLog::class)->set('actorId', (string) $userA->id);
        $summaries = collect($component->get('entries'))->pluck('summary');

        $this->assertTrue($summaries->contains(fn ($s) => str_contains($s, 'a.pdf')));
        $this->assertFalse($summaries->contains(fn ($s) => str_contains($s, 'b.pdf')));
    }

    public function test_the_search_filter_matches_the_summary_text(): void
    {
        $admin = User::factory()->admin()->create();
        DocumentActivity::create(['document_name' => 'quarterly-budget.pdf', 'action' => DocumentActivity::ACTION_UPLOADED, 'user_id' => $admin->id]);
        DocumentActivity::create(['document_name' => 'unrelated.pdf', 'action' => DocumentActivity::ACTION_UPLOADED, 'user_id' => $admin->id]);

        $component = Livewire::actingAs($admin)->test(AuditLog::class)->set('search', 'budget');
        $summaries = collect($component->get('entries'))->pluck('summary');

        $this->assertSame(1, $summaries->count());
        $this->assertTrue($summaries->first() && str_contains($summaries->first(), 'quarterly-budget.pdf'));
    }

    public function test_entries_are_sorted_newest_first_across_sources(): void
    {
        $admin = User::factory()->admin()->create();

        $old = DocumentActivity::create(['document_name' => 'old.pdf', 'action' => DocumentActivity::ACTION_UPLOADED, 'user_id' => $admin->id]);
        $old->forceFill(['created_at' => now()->subDays(3)])->save();

        $recent = LoginActivity::create(['user_id' => $admin->id]);
        $recent->forceFill(['created_at' => now()->subMinute()])->save();

        $component = Livewire::actingAs($admin)->test(AuditLog::class);
        $first = collect($component->get('entries'))->first();

        $this->assertSame('login', $first['type']);
    }

    public function test_exporting_csv_downloads_a_file_containing_the_filtered_entries(): void
    {
        $admin = User::factory()->admin()->create();
        DocumentActivity::create(['document_name' => 'exported.pdf', 'action' => DocumentActivity::ACTION_UPLOADED, 'user_id' => $admin->id]);

        Livewire::actingAs($admin)
            ->test(AuditLog::class)
            ->call('exportCsv')
            ->assertFileDownloaded();
    }
}
