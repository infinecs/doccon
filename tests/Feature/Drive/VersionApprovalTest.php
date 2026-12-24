<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\ShareLink;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use App\Notifications\DocumentReviewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\Concerns\MakesPdfs;
use Tests\TestCase;

class VersionApprovalTest extends TestCase
{
    use EveryoneSharesATeam, MakesPdfs, RefreshDatabase;

    protected User $owner;

    protected User $manager;

    protected User $reader;

    protected Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        Storage::fake('local');
        Notification::fake();

        $this->owner = User::factory()->create();
        $this->manager = User::factory()->approver()->create();
        $this->reader = User::factory()->create();

        Storage::disk('local')->put('documents/v1.pdf', $this->pdf('first wording'));
        $this->document = Document::factory()->for($this->owner)->create([
            'original_name' => 'Policy.pdf',
            'path' => 'documents/v1.pdf',
            'mime_type' => 'application/pdf',
            'content' => 'first wording',
            'status' => Document::STATUS_APPROVED,
            'approved_by' => $this->manager->id,
            'approved_at' => now()->subDay(),
        ]);
    }

    protected function addVersion(string $contents, ?User $user = null): void
    {
        Livewire::actingAs($user ?? $this->owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openNewVersion', $this->document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('new.pdf', $this->pdf($contents)))
            ->set('newVersionChangeType', 'major')
            ->call('saveNewVersion')
            ->assertHasNoErrors();

        $this->document->refresh();
    }

    protected function approvals(?User $user = null)
    {
        return Livewire::actingAs($user ?? $this->manager)->test(Approvals::class);
    }

    protected function downloadAs(User $user): string
    {
        return $this->actingAs($user)->get(route('documents.download', $this->document))->assertOk()->streamedContent();
    }

    public function test_everyone_keeps_the_approved_version_while_a_new_one_is_pending(): void
    {
        $link = ShareLink::create(['document_id' => $this->document->id, 'created_by' => $this->owner->id, 'token' => 'abc', 'visibility' => 'public']);

        $this->addVersion('second wording');

        $this->assertStringContainsString('(first wording)', $this->downloadAs($this->reader));
        $this->actingAs($this->reader)->get(route('share.show', $link->token))->assertOk();

        Livewire::actingAs($this->reader)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->assertSee('Policy.pdf')->assertDontSee('v2 pending')
            ->set('search', 'second wording')->assertDontSee('Policy.pdf');
        Livewire::actingAs($this->owner)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->assertSee('v2 pending');
        Livewire::actingAs($this->manager)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->assertSee('v2 pending');

        Notification::assertSentTo($this->manager, DocumentPendingApproval::class, fn ($notification) => str_contains($notification->toArray($this->manager)['message'], 'uploaded version 2 of "Policy.pdf"'));
    }

    public function test_approving_a_new_version_makes_it_current_and_supersedes_the_old_one(): void
    {
        $this->addVersion('second wording');

        $this->approvals()->assertSee('New version 2')->call('approve', $this->document->id)->assertHasNoErrors()->assertSee('Nothing to review');

        $this->document->refresh();
        $this->assertSame(2, $this->document->current_version);
        $this->assertTrue($this->document->isApproved());
        $this->assertSame('second wording', $this->document->content);
        $this->assertStringContainsString('(second wording)', $this->downloadAs($this->reader));

        $old = $this->document->versions()->sole();
        $this->assertSame(1, $old->version_number);
        $this->assertTrue($old->isApproved());
        $this->assertSame($this->manager->id, $old->reviewed_by);

        // Superseded versions were approved, so anyone who can open the document can still get them.
        $this->actingAs($this->reader)->get(route('documents.versions.download', [$this->document, $old]))->assertOk();
        Livewire::actingAs($this->reader)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->call('openVersionHistory', $this->document->id)->assertSee('Superseded');

        $this->assertDatabaseHas('document_reviews', ['document_id' => $this->document->id, 'version_number' => 2, 'decision' => 'approved']);
        Notification::assertSentTo($this->owner, DocumentReviewed::class, fn ($notification) => str_starts_with($notification->toArray($this->owner)['message'], 'Version 2 of "Policy.pdf" was approved'));
    }

    public function test_rejecting_a_new_version_leaves_the_approved_one_in_use(): void
    {
        $this->addVersion('second wording');

        $this->approvals()
            ->call('startReject', $this->document->id)
            ->set('rejectionReason', 'Wrong logo')
            ->call('reject')
            ->assertHasNoErrors();

        $this->document->refresh();
        $this->assertTrue($this->document->isApproved());
        $this->assertSame(1, $this->document->current_version);
        $this->assertStringContainsString('(first wording)', $this->downloadAs($this->reader));

        $rejected = $this->document->versions()->sole();
        $this->assertTrue($rejected->isRejected());
        $this->assertSame('Wrong logo', $rejected->rejection_reason);

        Livewire::actingAs($this->owner)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->assertSee('v2 rejected')->assertSee('Wrong logo');
        Notification::assertSentTo($this->owner, DocumentReviewed::class, function ($notification) {
            $data = $notification->toArray($this->owner);

            return $data['status'] === 'rejected' && $data['rejection_reason'] === 'Wrong logo' && str_contains($data['message'], 'Version 1 is still in use');
        });

        // The fix gets its own number.
        $this->addVersion('third wording');
        $this->assertSame(3, $this->document->pendingVersion->version_number);
        $this->assertTrue($rejected->fresh()->isRejected());
    }

    public function test_unapproved_versions_are_only_for_the_owner_and_approvers(): void
    {
        $this->addVersion('second wording');
        $this->addVersion('third wording');

        $withdrawn = $this->document->versions()->where('version_number', 2)->sole();
        $this->assertSame(DocumentVersion::STATUS_WITHDRAWN, $withdrawn->status);

        foreach ([$withdrawn, $this->document->pendingVersion] as $version) {
            foreach (['download', 'preview'] as $action) {
                $url = route("documents.versions.{$action}", [$this->document, $version]);

                $this->actingAs($this->reader)->get($url)->assertForbidden();
                $this->actingAs($this->owner)->get($url)->assertOk();
                $this->actingAs($this->manager)->get($url)->assertOk();
            }
        }

        $this->assertCount(0, Livewire::actingAs($this->reader)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->call('openVersionHistory', $this->document->id)->get('versionHistoryVersions'));
        $this->assertCount(2, Livewire::actingAs($this->owner)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])->call('openVersionHistory', $this->document->id)->get('versionHistoryVersions'));
    }

    public function test_restoring_a_version_needs_approval(): void
    {
        $this->addVersion('second wording');
        $this->approvals()->call('startReject', $this->document->id)->set('rejectionReason', 'No')->call('reject');
        $rejected = $this->document->versions()->sole();

        $drive = Livewire::actingAs($this->owner)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->call('openVersionHistory', $this->document->id)
            ->assertSee('Resubmit')
            ->call('restoreVersion', $this->document->id, $rejected->id)
            ->assertHasNoErrors();

        $this->document->refresh();
        $this->assertSame(1, $this->document->current_version);
        $this->assertStringContainsString('(first wording)', $this->downloadAs($this->reader));
        $this->assertSame(3, $this->document->pendingVersion->version_number);

        $this->actingAs($this->owner);
        $drive->call('restoreVersion', $this->document->id, $this->document->pendingVersion->id)->assertNotFound();

        $this->approvals()->call('approve', $this->document->id);
        $this->assertStringContainsString('(second wording)', $this->downloadAs($this->reader));
        $this->assertSame(3, $this->document->fresh()->current_version);
    }

    public function test_a_super_admins_version_takes_over_at_once_and_withdraws_a_pending_one(): void
    {
        $this->addVersion('second wording');
        $this->addVersion('third wording', User::factory()->superadmin()->create());

        $this->assertSame(3, $this->document->current_version);
        $this->assertNull($this->document->pendingVersion);
        $this->assertNull($this->document->newerVersion());
        $this->assertStringContainsString('(third wording)', $this->downloadAs($this->reader));
        $this->assertSame([2 => 'withdrawn', 1 => 'approved'], $this->document->versions()->pluck('status', 'version_number')->all());
    }

    public function test_a_document_that_was_never_approved_is_updated_in_place(): void
    {
        $this->document->update(['status' => Document::STATUS_REJECTED, 'rejection_reason' => 'Typo']);
        $this->addVersion('second wording');

        $this->assertSame(2, $this->document->current_version);
        $this->assertTrue($this->document->isPending());
        $this->assertNull($this->document->rejection_reason);
        $this->assertSame('rejected', $this->document->versions()->sole()->status);
        $this->actingAs($this->reader)->get(route('documents.download', $this->document))->assertForbidden();
    }

    public function test_nobody_can_approve_a_version_they_uploaded(): void
    {
        $admin = User::factory()->admin()->create();
        $this->addVersion('second wording', $admin);

        $this->approvals($admin)->assertSee('Awaiting another approver')->call('approve', $this->document->id)->assertForbidden();
        $this->assertSame(1, $this->document->fresh()->current_version);

        $this->approvals()->assertSee($admin->name)->call('approve', $this->document->id)->assertHasNoErrors();
        $this->assertSame($admin->id, $this->document->fresh()->version_uploaded_by);
        Notification::assertSentTo([$this->owner, $admin], DocumentReviewed::class);
    }

    public function test_a_decision_does_not_apply_to_a_version_uploaded_after_the_page_was_opened(): void
    {
        $this->addVersion('second wording');
        $single = $this->approvals();
        $bulk = $this->approvals()->set('selected', [$this->document->id]);
        $this->addVersion('third wording');
        $this->actingAs($this->manager);

        $single->set('sortDirection', 'desc')->call('approve', $this->document->id)->assertHasErrors('review');
        $bulk->call('bulkApprove')->assertHasErrors('review');
        $this->assertSame(1, $this->document->fresh()->current_version);

        $single->call('approve', $this->document->id)->assertHasNoErrors();
        $this->assertSame(3, $this->document->fresh()->current_version);

        // Already reviewed by someone else.
        $bulk->set('selected', [$this->document->id])->call('bulkApprove')->assertHasErrors('review');
        $this->assertDatabaseCount('document_reviews', 1);
    }

    public function test_versions_of_trashed_documents_are_not_up_for_review(): void
    {
        $this->addVersion('second wording');
        $this->document->delete();

        $this->assertCount(0, $this->approvals()->get('pending'));
    }
}
