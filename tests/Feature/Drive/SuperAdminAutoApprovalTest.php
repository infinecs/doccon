<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class SuperAdminAutoApprovalTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_a_superadmins_upload_is_automatically_approved(): void
    {
        Notification::fake();

        $superadmin = User::factory()->superadmin()->create();
        $file = UploadedFile::fake()->createWithContent('policy.pdf', '%PDF-1.4 test');

        Livewire::actingAs($superadmin)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $this->assertSame(Document::STATUS_APPROVED, $document->status);
        $this->assertNotNull($document->approved_at);
        Notification::assertNothingSent();
    }

    public function test_a_regular_managers_upload_still_requires_approval(): void
    {
        $manager = User::factory()->approver()->create();
        $file = UploadedFile::fake()->createWithContent('policy.pdf', '%PDF-1.4 test');

        Livewire::actingAs($manager)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $this->assertSame(Document::STATUS_PENDING, $document->status);
        $this->assertNull($document->approved_at);
    }

    public function test_a_superadmins_new_version_is_also_automatically_approved(): void
    {
        Notification::fake();

        $superadmin = User::factory()->superadmin()->create();
        $original = UploadedFile::fake()->createWithContent('policy.pdf', '%PDF-1.4 test');

        Livewire::actingAs($superadmin)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$original])
            ->call('uploadFiles');

        $newVersion = UploadedFile::fake()->createWithContent('policy.pdf', '%PDF-1.4 test');

        Livewire::actingAs($superadmin)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$newVersion])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $this->assertSame(Document::STATUS_APPROVED, $document->status);
        $this->assertSame(2, $document->current_version);
        Notification::assertNothingSent();
    }

    public function test_an_admins_upload_still_requires_approval_since_superadmin_alone_is_exempt(): void
    {
        $admin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->createWithContent('policy.pdf', '%PDF-1.4 test');

        Livewire::actingAs($admin)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $this->assertSame(Document::STATUS_PENDING, Document::sole()->status);
    }
}
