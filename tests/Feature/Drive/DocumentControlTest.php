<?php

namespace Tests\Feature\Drive;

use App\Livewire\Admin\Dashboard;
use App\Livewire\CommandPalette;
use App\Livewire\Drive\DocumentList;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\DocumentReadRequest;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\ShareLink;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ReviewReminder;
use App\Services\DocumentVersioning;
use App\Services\Spreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MakesPdfs;
use Tests\TestCase;
use ZipArchive;

/**
 * Review dates, the document list, obsolete documents and the admin dashboard.
 */
class DocumentControlTest extends TestCase
{
    use MakesPdfs, RefreshDatabase;

    protected Team $finance;

    protected User $owner;

    protected User $approver;

    protected User $outsider;

    protected User $admin;

    protected Folder $folder;

    protected Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        $this->travelTo('2026-06-15 10:00');

        $this->finance = Team::create(['name' => 'Finance']);
        $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
        $this->approver = User::factory()->approver()->create(['name' => 'Aminah Approver']);
        $this->outsider = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        $this->finance->members()->attach([$this->owner->id, $this->approver->id]);

        $this->folder = Folder::factory()->for($this->admin)->create(['name' => 'Finance', 'team_id' => $this->finance->id]);
        Storage::disk('local')->put('documents/v1.pdf', $this->pdf('wording'));
        $this->document = $this->makeDocument(['original_name' => 'Budget.pdf', 'path' => 'documents/v1.pdf']);
    }

    protected function makeDocument(array $attributes = []): Document
    {
        return Document::factory()->for($this->owner)->create([
            'folder_id' => $this->folder->id,
            'status' => Document::STATUS_APPROVED,
            'approved_by' => $this->approver->id,
            'approved_at' => '2026-01-31 08:00',
            ...$attributes,
        ]);
    }

    protected function drive(User $user, ?Folder $folder = null)
    {
        return Livewire::actingAs($user)->test(DriveIndex::class, ['folderId' => ($folder ?? $this->folder)->id]);
    }

    protected function list(User $user, array $query = [])
    {
        return Livewire::withQueryParams($query)->actingAs($user)->test(DocumentList::class);
    }

    protected function retire(?Document $replacement = null): void
    {
        $this->drive($this->approver)
            ->call('openMakeObsolete', $this->document->id)
            ->set('obsoleteReason', 'Merged into the new policy')
            ->set('replacedById', (string) $replacement?->id)
            ->call('makeObsolete')
            ->assertHasNoErrors();

        $this->document->refresh();
    }

    // Review dates

    public function test_subfolders_follow_the_folders_review_period_unless_they_have_their_own(): void
    {
        $sub = Folder::factory()->for($this->admin)->create(['parent_id' => $this->folder->id]);
        $document = $this->makeDocument(['folder_id' => $sub->id]);
        $this->assertNull($document->reviewDueAt());

        $this->drive($this->approver)->call('openReviewPeriod', $this->folder->id)->set('reviewPeriod', '6')->call('saveReviewPeriod')->assertHasNoErrors();
        // 31 January plus six months.
        $this->assertSame('2026-07-31', $document->fresh()->reviewDueAt()->toDateString());

        $this->drive($this->approver)->call('openReviewPeriod', $sub->id)->assertSee('every 6 months')->set('reviewPeriod', '24')->call('saveReviewPeriod');
        $this->assertSame('2028-01-31', $document->fresh()->reviewDueAt()->toDateString());

        $this->drive($this->approver)->call('openReviewPeriod', $sub->id)->set('reviewPeriod', '0')->call('saveReviewPeriod');
        $this->assertNull($document->fresh()->reviewDueAt());

        $this->drive($this->approver)->call('openReviewPeriod', $sub->id)->set('reviewPeriod', '5')->call('saveReviewPeriod')->assertHasErrors('reviewPeriod');
        $this->drive($this->owner)->call('openReviewPeriod', $this->folder->id)->assertForbidden();
    }

    public function test_marking_a_document_as_reviewed_or_approving_a_version_starts_the_next_period(): void
    {
        $this->folder->update(['review_months' => 3]);
        $this->assertTrue($this->document->fresh()->isReviewOverdue());

        $this->drive($this->owner)->assertSee('Review overdue')->call('openCompleteReview', $this->document->id)->assertForbidden();

        $this->drive($this->approver)->call('openCompleteReview', $this->document->id)->assertSee('Sep 15, 2026')
            ->call('completeReview')->assertHasNoErrors()->assertDontSee('Review overdue');
        $this->assertSame('2026-09-15', $this->document->fresh()->reviewDueAt()->toDateString());
        $this->assertDatabaseHas('document_activities', ['document_id' => $this->document->id, 'action' => 'reviewed', 'user_id' => $this->approver->id]);

        $this->travelTo('2026-07-20 10:00');
        Storage::disk('local')->put('documents/v2.pdf', $this->pdf('new'));
        app(DocumentVersioning::class)->submit($this->document, 'documents/v2.pdf', 'application/pdf', 5, $this->owner);
        app(DocumentVersioning::class)->approve($this->document->fresh(), $this->approver);
        $this->assertSame('2026-10-20', $this->document->fresh()->reviewDueAt()->toDateString());
    }

    public function test_reminders_go_out_before_the_date_when_overdue_and_then_monthly(): void
    {
        $this->folder->update(['review_months' => 6]); // Due 31 July 2026.
        $this->makeDocument(['folder_id' => null]);

        $sent = 0;
        $expect = function (string $date, bool $reminds) use (&$sent) {
            $this->travelTo("{$date} 08:00");
            $this->artisan('app:remind-reviews')->assertSuccessful();
            $sent += $reminds ? 1 : 0;
            Notification::assertSentToTimes($this->owner, ReviewReminder::class, $sent);
            Notification::assertSentToTimes($this->approver, ReviewReminder::class, $sent);
        };

        $expect('2026-06-30', false);
        $expect('2026-07-01', true);
        $expect('2026-07-02', false);
        $expect('2026-07-31', false);
        $expect('2026-08-01', true);
        $expect('2026-08-20', false);
        $expect('2026-08-31', true);

        Notification::assertNotSentTo([$this->outsider, $this->admin], ReviewReminder::class);
        Notification::assertSentTo($this->owner, ReviewReminder::class, fn ($notification) => $notification->toArray($this->owner)['message'] === '"Budget" was due for review on 31 Jul 2026.'
            && str_contains((string) $notification->toMail($this->owner)->render(), 'mark it as reviewed'));

        $this->owner->update(['notify_email_review_due' => false]);
        $this->assertSame(['database'], (new ReviewReminder(collect()))->via($this->owner));
    }

    // Document list

    public function test_the_list_shows_what_each_person_may_open(): void
    {
        $private = Folder::factory()->for($this->admin)->create(['team_id' => $this->finance->id]);
        FolderPermission::create(['folder_id' => $private->id, 'user_id' => $this->owner->id, 'access' => 'viewer']);
        $this->makeDocument(['folder_id' => $private->id, 'original_name' => 'Salaries.pdf']);
        $this->makeDocument(['original_name' => 'Draft.pdf', 'status' => Document::STATUS_PENDING]);

        $this->list($this->owner)->assertSee('Budget')->assertSee('Salaries')->assertSee('Finance')->assertSee('Aminah Approver')->assertSee('Jan 31, 2026')->assertDontSee('Draft');
        $this->list($this->outsider)->assertSee('Budget')->assertDontSee('Salaries')->assertDontSee('Make obsolete');
        $this->actingAs($this->outsider)->get(route('documents.index'))->assertOk();
    }

    public function test_codes_are_typed_in_and_never_used_twice(): void
    {
        $other = $this->makeDocument(['code' => 'FIN-001', 'original_name' => 'Old.pdf']);
        $other->delete();

        $list = $this->list($this->owner)
            ->call('openDocumentDetails', $this->document->id)
            ->set('detailsCode', 'FIN-001')->call('saveDocumentDetails')->assertHasErrors('detailsCode')
            ->set('detailsCode', ' FIN-002 ')->set('detailsTitle', 'Annual budget')->call('saveDocumentDetails')->assertHasNoErrors()
            ->assertSee('FIN-002')->assertSee('Annual budget');
        $this->assertSame(['FIN-002', 'Annual budget', 'Budget.pdf'], [$this->document->fresh()->code, $this->document->fresh()->title, $this->document->fresh()->original_name]);
        $this->assertDatabaseHas('document_activities', ['action' => 'details_changed', 'note' => 'from no code, no title to FIN-002, Annual budget']);

        $list->set('search', 'fin-002')->assertSee('Annual budget')->set('search', 'nothing')->assertDontSee('Annual budget');
        $this->drive($this->outsider)->set('search', 'FIN-002')->assertSee('Budget.pdf');

        $this->list($this->outsider)->call('openDocumentDetails', $this->document->id)->assertForbidden();
    }

    public function test_the_list_filters_and_sorts(): void
    {
        $this->folder->update(['review_months' => 3]);
        $this->document->update(['code' => 'FIN-10']);
        $this->makeDocument(['title' => 'No code yet', 'approved_at' => now()]);
        $this->makeDocument(['title' => 'Second', 'code' => 'FIN-2', 'approved_at' => now()->subMonths(3)->addWeek()]);
        $names = fn (array $query) => $this->list($this->admin, $query)->get('documents')->map->displayTitle()->all();

        $this->assertSame(['Second', 'Budget', 'No code yet'], $names([]));
        $this->assertSame(['Budget'], $names(['show' => 'overdue']));
        $this->assertSame(['Second', 'Budget'], $names(['show' => 'review']));
        $this->assertSame(['No code yet'], $names(['show' => 'no-code']));
        $this->assertSame([], $names(['team' => 'none']));
        $this->assertCount(3, $names(['team' => (string) $this->finance->id]));
        $this->assertCount(3, $names(['show' => 'nonsense']));
    }

    public function test_the_excel_file_keeps_versions_as_text_and_dates_as_dates(): void
    {
        $this->folder->update(['review_months' => 12]);
        $this->document->update(['code' => 'FIN-001', 'title' => 'Cash & "Bank"', 'version_label' => '1.10']);

        $this->list($this->owner)->call('export')->assertFileDownloaded('document-list-2026-06-15.xlsx');

        $path = app(Spreadsheet::class)->write('Documents', ['Version' => 10, 'Title' => 10, 'Date' => 10], [['1.10', 'Cash & "Bank"', $this->document->approved_at]]);
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($path);

        $cells = $sheet->sheetData->row[1]->c;
        $this->assertSame(['1.10', 'inlineStr'], [(string) $cells[0]->is->t, (string) $cells[0]['t']]);
        $this->assertSame('Cash & "Bank"', (string) $cells[1]->is->t);
        $this->assertSame('46053', (string) $cells[2]->v); // 31 January 2026.
    }

    // Obsolete documents

    public function test_an_obsolete_document_leaves_drive_but_stays_on_record(): void
    {
        $replacement = $this->makeDocument(['original_name' => 'New budget.pdf']);
        $link = ShareLink::create(['document_id' => $this->document->id, 'created_by' => $this->admin->id, 'token' => 'abc', 'visibility' => 'public']);
        DocumentReadRequest::create(['document_id' => $this->document->id, 'user_id' => $this->outsider->id, 'requested_by' => $this->owner->id]);
        $this->folder->update(['review_months' => 3]);

        $this->retire($replacement);

        foreach ([$this->owner, $this->approver, $this->admin] as $person) {
            $names = $this->drive($person)->assertDontSee('"name":"Budget.pdf"', false)->get('documents')->pluck('original_name')->all();
            $this->assertSame(['New budget.pdf'], $names);
        }

        $this->assertCount(0, $this->drive($this->owner)->set('search', 'Budget.pdf')->get('documents')->where('id', $this->document->id));
        $this->assertCount(0, Livewire::actingAs($this->owner)->test(CommandPalette::class)->set('query', 'Budget.pdf')->get('matchingDocuments')->where('id', $this->document->id));
        $this->assertCount(0, $this->drive($this->outsider)->get('documentsToRead'));
        $this->get(route('share.show', $link->token))->assertGone();
        $this->assertNull($this->document->reviewDueAt());

        // On record for its own team and admins, marked as obsolete. Others can't open it.
        $this->list($this->owner)->assertDontSee('"Budget"')->set('show', 'obsolete')
            ->assertSee('Budget')->assertSee('Merged into the new policy')->assertSee('Replaced by')->assertSee('New budget')
            ->call('export')->assertFileDownloaded('obsolete-documents-2026-06-15.xlsx');
        $this->assertStringContainsString(bin2hex('OBSOLETE'), $this->actingAs($this->owner)->get(route('documents.download', $this->document))->assertOk()->streamedContent());
        $this->assertCount(0, $this->list($this->outsider, ['show' => 'obsolete'])->get('documents'));
        $this->actingAs($this->outsider)->get(route('documents.preview', $this->document))->assertForbidden();
        $this->assertDatabaseHas('document_activities', ['action' => 'made_obsolete', 'note' => 'Merged into the new policy Replaced by New budget.pdf.']);
    }

    public function test_nothing_new_happens_to_an_obsolete_document(): void
    {
        $this->retire();

        $this->drive($this->owner)->call('openNewVersion', $this->document->id)->assertForbidden();
        $this->drive($this->owner)->call('duplicateDocument', $this->document->id)->assertForbidden();
        $this->drive($this->owner)->call('deleteDocument', $this->document->id)->assertForbidden();
        $this->drive($this->approver)->call('openShareLinks', "document-{$this->document->id}")->assertForbidden();
        $this->drive($this->owner)->call('openReaders', $this->document->id)->assertForbidden();

        // The folder isn't empty, even though it looks like it.
        $this->drive($this->admin)->call('deleteFolder', $this->folder->id)->assertHasErrors('folder')->assertSee('still holds obsolete documents');

        // A file with the same name is a new document.
        $this->drive($this->owner)->set('uploads', [UploadedFile::fake()->createWithContent('Budget.pdf', $this->pdf('new'))])->call('uploadFiles')->assertHasNoErrors();
        $this->assertSame(2, Document::where('original_name', 'Budget.pdf')->count());
        $this->assertNull($this->document->fresh()->pendingVersion);
    }

    public function test_only_approvers_retire_documents_and_they_can_put_them_back(): void
    {
        $this->drive($this->owner)->call('openMakeObsolete', $this->document->id)->assertForbidden();
        $this->drive($this->approver)->call('openMakeObsolete', $this->document->id)->call('makeObsolete')->assertHasErrors('obsoleteReason');

        app(DocumentVersioning::class)->submit($this->document, 'documents/v1.pdf', 'application/pdf', 5, $this->owner);
        $this->drive($this->approver)->call('openMakeObsolete', $this->document->id)->set('obsoleteReason', 'x')->call('makeObsolete')
            ->assertHasErrors('obsoleteReason')->assertSee('waiting for approval');
        app(DocumentVersioning::class)->reject($this->document->fresh(), $this->approver, 'no');

        $this->retire();
        $this->list($this->owner)->call('reinstateDocument', $this->document->id)->assertForbidden();
        $this->list($this->approver)->call('reinstateDocument', $this->document->id)->assertHasNoErrors();
        $this->assertFalse($this->document->fresh()->isObsolete());
        $this->drive($this->outsider)->assertSee('Budget.pdf');
    }

    // Dashboard

    public function test_the_dashboard_counts_what_needs_attention_by_team(): void
    {
        $this->folder->update(['review_months' => 3]);
        $quality = Team::create(['name' => 'Quality']);
        $quality->members()->attach($this->outsider);
        $this->makeDocument(['status' => Document::STATUS_PENDING]);
        DocumentReadRequest::create(['document_id' => $this->document->id, 'team_id' => $quality->id, 'requested_by' => $this->owner->id]);

        $dashboard = Livewire::actingAs($this->admin)->test(Dashboard::class)->assertOk()->assertSee($this->outsider->name);
        $rows = $dashboard->get('rows')->keyBy('name');

        $this->assertSame(['in_use' => 1, 'pending' => 1, 'overdue' => 1, 'due_soon' => 0, 'unread' => 0], array_slice($rows['Finance'], 2));
        $this->assertSame(['in_use' => 0, 'pending' => 0, 'overdue' => 0, 'due_soon' => 0, 'unread' => 1], array_slice($rows['Quality'], 2));

        Livewire::actingAs($this->approver)->test(Dashboard::class)->assertForbidden();
    }

    public function test_admins_are_told_about_folders_without_a_team_and_can_choose_one(): void
    {
        $loose = Folder::factory()->for($this->owner)->create(['name' => 'Loose papers']);
        Folder::factory()->for($this->owner)->create(['parent_id' => $loose->id, 'name' => 'Inside']);

        Livewire::actingAs($this->admin)->test(DriveIndex::class)->assertSee('1 folder has no team')->assertSee('No team');
        Livewire::actingAs($this->approver)->test(DriveIndex::class)->assertDontSee('has no team');

        Livewire::actingAs($this->admin)->test(Dashboard::class)
            ->assertSee('Loose papers')->assertDontSee('Inside')
            ->call('assignTeam', $loose->id)->assertHasErrors("folderTeam.{$loose->id}")
            ->set("folderTeam.{$loose->id}", (string) $this->finance->id)
            ->call('assignTeam', $loose->id)->assertHasNoErrors()
            ->assertDontSee('Loose papers');

        $this->assertSame($this->finance->id, $loose->fresh()->team_id);
    }
}
