<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Users;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use LogicException;
use Tests\TestCase;

class UserDeletionHandoverTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Folder, 2: Document, 3: Document, 4: Document}
     */
    protected function leaverWithFiles(): array
    {
        $leaver = User::factory()->create();
        $colleague = User::factory()->create();
        $folder = Folder::factory()->for($leaver)->create();
        $own = Document::factory()->for($folder)->for($leaver)->create();
        $colleagues = Document::factory()->for($folder)->for($colleague)->create();
        $trashed = Document::factory()->for($leaver)->create();
        $trashed->delete();

        return [$leaver, $folder, $own, $colleagues, $trashed];
    }

    public function test_files_move_to_the_admin_who_deletes_the_user(): void
    {
        User::factory()->superadmin()->create();
        $admin = User::factory()->admin()->create();
        [$leaver, $folder, $own, $colleagues, $trashed] = $this->leaverWithFiles();

        Livewire::actingAs($admin)->test(Users::class)->call('delete', $leaver->id)->assertHasNoErrors();

        $this->assertModelMissing($leaver);
        $this->assertSame($admin->id, $folder->fresh()->user_id);
        $this->assertSame($admin->id, $own->fresh()->user_id);
        $this->assertSame($admin->id, Document::withTrashed()->find($trashed->id)->user_id);
        $this->assertNotSame($admin->id, $colleagues->fresh()->user_id);
    }

    public function test_bulk_delete_keeps_files_too(): void
    {
        $admin = User::factory()->admin()->create();
        [$leaver, $folder] = $this->leaverWithFiles();

        Livewire::actingAs($admin)->test(Users::class)->set('selected', [$leaver->id])->call('bulkDelete');

        $this->assertModelMissing($leaver);
        $this->assertSame($admin->id, $folder->fresh()->user_id);
    }

    public function test_files_go_to_an_active_super_admin_when_someone_deletes_their_own_account(): void
    {
        User::factory()->admin()->create();
        User::factory()->superadmin()->create()->forceFill(['suspended_at' => now()])->save();
        $superadmin = User::factory()->superadmin()->create();
        [$leaver, $folder] = $this->leaverWithFiles();

        $this->actingAs($leaver);
        Volt::test('profile.delete-user-form')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();

        $this->assertModelMissing($leaver);
        $this->assertSame($superadmin->id, $folder->fresh()->user_id);
    }

    public function test_the_last_administrator_cannot_delete_their_own_account(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin);
        Volt::test('profile.delete-user-form')->set('password', 'password')->call('deleteUser')->assertHasErrors('password');

        $this->assertModelExists($superadmin);
        $this->assertAuthenticatedAs($superadmin);
    }

    public function test_deletion_is_refused_rather_than_losing_files_when_nobody_can_take_over(): void
    {
        [$leaver, $folder] = $this->leaverWithFiles();

        try {
            $leaver->delete();
            $this->fail('Expected the deletion to be refused.');
        } catch (LogicException) {
            $this->assertModelExists($leaver);
            $this->assertModelExists($folder);
        }
    }
}
