<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ReadConfirmationRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class ReadConfirmationTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected User $owner;

    protected User $reader;

    protected Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        Storage::fake('local');
        Notification::fake();

        $this->owner = User::factory()->create();
        $this->reader = User::factory()->create(['name' => 'Riley Reader']);

        Storage::disk('local')->put('documents/policy.txt', 'wording');
        $this->document = Document::factory()->for($this->owner)->create([
            'original_name' => 'Policy.txt',
            'path' => 'documents/policy.txt',
            'mime_type' => 'text/plain',
            'status' => Document::STATUS_APPROVED,
            'approved_at' => now()->subDay(),
        ]);
    }

    protected function drive(User $user): Testable
    {
        return Livewire::actingAs($user)->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id]);
    }

    protected function ask(User $person): Testable
    {
        return $this->drive($this->owner)->call('openReaders', $this->document->id)->set('newReaderUserId', (string) $person->id)->call('addReader');
    }

    public function test_someone_asked_to_read_a_file_confirms_it_after_opening_it(): void
    {
        $this->ask($this->reader)->assertHasNoErrors()->assertSee('Asked 1 person.')->assertSee('0 of 1 confirmed');
        Notification::assertSentTo($this->reader, ReadConfirmationRequested::class, fn ($notification, $channels) => $channels === ['database', 'mail']
            && $notification->toArray($this->reader)['message'] === "{$this->owner->name} asked you to read \"Policy.txt\" and confirm it.");

        $drive = $this->drive($this->reader)
            ->assertSee('asked to read 1 file and confirm it', false)
            ->assertSee('Please read')
            ->call('openToRead')
            ->call('confirmRead', $this->document->id)
            ->assertHasErrors('read');
        $this->assertDatabaseCount('document_read_confirmations', 0);

        $drive->call('openPreview', $this->document->id)
            ->call('confirmRead', $this->document->id)
            ->assertHasNoErrors()
            ->assertSee('You confirmed reading version 1')
            ->assertDontSee('Please read')
            ->call('confirmRead', $this->document->id);

        $this->assertDatabaseCount('document_read_confirmations', 1);
        $this->assertDatabaseHas('document_activities', ['action' => 'read_confirmed', 'user_id' => $this->reader->id]);
        $this->drive($this->owner)->call('openReaders', $this->document->id)->assertSee('1 of 1 confirmed')->assertDontSee("Remind those who haven't", false);
    }

    public function test_a_team_request_covers_its_members_except_the_owner_and_anyone_without_access(): void
    {
        $folder = Folder::factory()->for($this->owner)->create();
        $this->document->update(['folder_id' => $folder->id]);
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $this->reader->id, 'access' => 'viewer']);

        $outsider = User::factory()->create();
        $suspended = User::factory()->create();
        $suspended->forceFill(['suspended_at' => now()])->save();
        $team = Team::factory()->create();
        $team->members()->attach([$this->owner->id, $this->reader->id, $outsider->id, $suspended->id]);

        $drive = $this->drive($this->owner)->call('openReaders', $this->document->id)->set('newReaderTeamId', (string) $team->id)->call('addReaderTeam')
            ->assertSee('Asked 1 person.')
            ->assertSee('0 of 2 confirmed')
            ->assertSee('No access to this file');

        Notification::assertSentTo($this->reader, ReadConfirmationRequested::class);
        Notification::assertNotSentTo([$this->owner, $outsider, $suspended], ReadConfirmationRequested::class);
        $this->drive($outsider)->assertDontSee('asked to read 1 file', false)->call('confirmRead', $this->document->id)->assertForbidden();

        // Someone who joins the team later has to read it too.
        $newcomer = User::factory()->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $newcomer->id, 'access' => 'viewer']);
        $team->members()->attach($newcomer);
        $this->assertCount(1, $this->drive($newcomer)->get('documentsToRead'));

        $this->actingAs($this->owner);
        $drive->call('removeReadRequest', $this->document->readRequests()->sole()->id);
        $this->assertCount(0, $this->drive($newcomer)->get('documentsToRead'));
    }

    public function test_a_new_version_has_to_be_confirmed_again_once_its_approved(): void
    {
        $manager = User::factory()->approver()->create();
        $this->ask($this->reader);
        $this->drive($this->reader)->call('openPreview', $this->document->id)->call('confirmRead', $this->document->id);
        Notification::fake();

        $this->travel(1)->hours();
        $this->drive($this->owner)->call('openNewVersion', $this->document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('v2.pdf', '%PDF-1.4 new wording'))
            ->call('saveNewVersion')->assertHasNoErrors();
        Notification::assertNotSentTo($this->reader, ReadConfirmationRequested::class);
        $this->assertCount(0, $this->drive($this->reader)->get('documentsToRead'));

        Livewire::actingAs($manager)->test(Approvals::class)->call('approve', $this->document->id);
        Notification::assertSentTo($this->reader, ReadConfirmationRequested::class, fn ($notification) => str_contains($notification->toArray($this->reader)['message'], 'has a new version'));

        // Having opened the old version isn't enough.
        $this->drive($this->reader)->call('confirmRead', $this->document->id)->assertHasErrors('read')
            ->call('openPreview', $this->document->id)->call('confirmRead', $this->document->id)->assertHasNoErrors();
        $this->assertEqualsCanonicalizing([1, 2], $this->document->readConfirmations()->pluck('version_number')->all());
    }

    public function test_reminders_go_to_people_who_have_not_confirmed_at_most_once_a_day(): void
    {
        $done = User::factory()->create();
        $this->ask($this->reader);
        $this->ask($done);
        $this->drive($done)->call('openPreview', $this->document->id)->call('confirmRead', $this->document->id);
        Notification::fake();

        $drive = $this->drive($this->owner)->call('openReaders', $this->document->id)->call('remindReaders')->assertSee('Reminder sent to 1 person.');
        $drive->call('remindReaders')->assertSee('already sent in the last 24 hours');

        Notification::assertSentToTimes($this->reader, ReadConfirmationRequested::class, 1);
        Notification::assertNotSentTo($done, ReadConfirmationRequested::class);
    }

    public function test_only_the_owner_or_an_admin_can_ask_and_only_about_approved_files(): void
    {
        $this->drive($this->reader)->call('openReaders', $this->document->id)->assertForbidden();
        $this->drive($this->reader)->set('readersDocumentId', $this->document->id)->set('newReaderUserId', (string) $this->owner->id)->call('addReader')->assertForbidden();
        $this->drive(User::factory()->admin()->create())->call('openReaders', $this->document->id)->assertOk();

        $this->ask($this->owner)->assertHasErrors('newReaderUserId');

        $this->document->update(['status' => Document::STATUS_PENDING]);
        $this->drive($this->owner)->call('openReaders', $this->document->id)->assertForbidden();
    }

    public function test_a_confirmation_is_kept_when_the_persons_account_is_deleted(): void
    {
        $this->ask($this->reader);
        $this->drive($this->reader)->call('openPreview', $this->document->id)->call('confirmRead', $this->document->id);

        $this->reader->delete();

        $this->assertDatabaseHas('document_read_confirmations', ['user_id' => null, 'user_name' => 'Riley Reader', 'version_number' => 1]);
    }
}
