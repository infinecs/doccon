<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class AdvancedSearchFiltersTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_the_file_type_filter_narrows_search_results(): void
    {
        $user = User::factory()->create();
        $pdf = Document::factory()->for($user)->create(['original_name' => 'report-pdf.pdf', 'mime_type' => 'application/pdf', 'status' => Document::STATUS_APPROVED]);
        $image = Document::factory()->for($user)->create(['original_name' => 'report-image.png', 'mime_type' => 'image/png', 'status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('search', 'report')
            ->set('fileTypeFilter', 'pdf');

        $names = $component->get('documents')->pluck('original_name');

        $this->assertTrue($names->contains('report-pdf.pdf'));
        $this->assertFalse($names->contains('report-image.png'));
    }

    public function test_the_upload_date_range_filters_search_results(): void
    {
        $user = User::factory()->create();
        $old = Document::factory()->for($user)->create(['original_name' => 'old-match.pdf', 'status' => Document::STATUS_APPROVED]);
        $old->forceFill(['created_at' => now()->subDays(30)])->save();
        $recent = Document::factory()->for($user)->create(['original_name' => 'recent-match.pdf', 'status' => Document::STATUS_APPROVED]);
        $recent->forceFill(['created_at' => now()])->save();

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('search', 'match')
            ->set('uploadedAfter', now()->subDay()->toDateString());

        $names = $component->get('documents')->pluck('original_name');

        $this->assertTrue($names->contains('recent-match.pdf'));
        $this->assertFalse($names->contains('old-match.pdf'));
    }

    public function test_the_size_range_filters_search_results(): void
    {
        $user = User::factory()->create();
        $small = Document::factory()->for($user)->create(['original_name' => 'small-match.pdf', 'size' => 10 * 1024, 'status' => Document::STATUS_APPROVED]);
        $large = Document::factory()->for($user)->create(['original_name' => 'large-match.pdf', 'size' => 5000 * 1024, 'status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('search', 'match')
            ->set('maxSizeKb', '100');

        $names = $component->get('documents')->pluck('original_name');

        $this->assertTrue($names->contains('small-match.pdf'));
        $this->assertFalse($names->contains('large-match.pdf'));
    }

    public function test_advanced_filters_do_not_affect_normal_folder_browsing(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        Document::factory()->for($user)->for($folder)->create(['mime_type' => 'image/png', 'status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('fileTypeFilter', 'pdf');

        $this->assertCount(1, $component->get('documents'));
    }

    public function test_clearing_search_resets_all_advanced_filters(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('search', 'anything')
            ->set('fileTypeFilter', 'pdf')
            ->set('minSizeKb', '10')
            ->call('clearSearch');

        $component->assertSet('fileTypeFilter', '')->assertSet('minSizeKb', '');
    }
}
