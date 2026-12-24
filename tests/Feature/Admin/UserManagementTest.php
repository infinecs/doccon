<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\UserForm;
use App\Livewire\Admin\Users;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_regular_user_is_forbidden_from_the_users_page(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Users::class)->assertForbidden();
    }

    public function test_a_manager_is_forbidden_from_the_users_page(): void
    {
        $manager = User::factory()->approver()->create();

        Livewire::actingAs($manager)->test(Users::class)->assertForbidden();
    }

    public function test_an_admin_can_create_a_user(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(UserForm::class)
            ->set('name', 'New Person')
            ->set('email', 'new.person@example.com')
            ->set('password', 'password123')
            ->set('role', 'approver')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'new.person@example.com',
            'role' => 'approver',
        ]);
    }

    public function test_an_admin_cannot_create_a_superadmin(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(UserForm::class)
            ->set('name', 'Wannabe Super')
            ->set('email', 'wannabe@example.com')
            ->set('password', 'password123')
            ->set('role', 'superadmin')
            ->call('save')
            ->assertHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'wannabe@example.com']);
    }

    public function test_a_superadmin_can_grant_the_superadmin_role(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $target = User::factory()->create();

        Livewire::actingAs($superadmin)
            ->test(UserForm::class, ['user' => $target])
            ->set('role', 'superadmin')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('superadmin', $target->refresh()->role);
    }

    public function test_an_admin_cannot_edit_a_superadmin(): void
    {
        $admin = User::factory()->admin()->create();
        $superadmin = User::factory()->superadmin()->create();

        Livewire::actingAs($admin)
            ->test(UserForm::class, ['user' => $superadmin])
            ->assertForbidden();
    }

    public function test_the_user_form_has_its_own_pages_and_returns_to_the_same_list(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['name' => 'Old Name']);

        $this->actingAs($admin)->get(route('admin.users', ['q' => 'Old']))
            ->assertSee(route('admin.users.create', ['q' => 'Old']))
            ->assertSee(route('admin.users.edit', ['user' => $target, 'q' => 'Old']));
        $this->get(route('admin.users.create'))->assertOk()->assertSee('New user');
        $this->get(route('admin.users.edit', $target))->assertOk()->assertSee('Edit user');

        Livewire::withQueryParams(['q' => 'Old'])
            ->test(UserForm::class, ['user' => $target])
            ->assertSet('name', 'Old Name')
            ->set('name', 'New Name')
            ->call('save')
            ->assertRedirect(route('admin.users', ['q' => 'Old']));

        $this->assertSame('New Name', $target->refresh()->name);
        $this->get(route('admin.users'))->assertSee('New Name was updated.');
    }

    public function test_only_admins_can_open_the_user_form(): void
    {
        $this->actingAs(User::factory()->approver()->create());

        $this->get(route('admin.users.create'))->assertForbidden();
        $this->get(route('admin.users.edit', User::factory()->create()))->assertForbidden();
    }

    public function test_an_admin_can_delete_another_admin_but_not_a_superadmin(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $superadmin = User::factory()->superadmin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('delete', $otherAdmin->id);

        $this->assertNull(User::find($otherAdmin->id));

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('delete', $superadmin->id)
            ->assertForbidden();

        $this->assertNotNull(User::find($superadmin->id));
    }

    public function test_a_user_cannot_delete_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('delete', $admin->id)
            ->assertForbidden();

        $this->assertNotNull(User::find($admin->id));
    }

    public function test_an_admin_can_suspend_and_reactivate_a_user(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('toggleSuspend', $target->id)
            ->assertHasNoErrors();

        $target->refresh();
        $this->assertTrue($target->isSuspended());
        $this->assertSame($admin->id, $target->suspended_by);

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('toggleSuspend', $target->id);

        $this->assertFalse($target->fresh()->isSuspended());
    }

    public function test_a_user_cannot_suspend_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('toggleSuspend', $admin->id)
            ->assertForbidden();

        $this->assertFalse($admin->fresh()->isSuspended());
    }

    public function test_an_admin_cannot_suspend_a_superadmin(): void
    {
        $admin = User::factory()->admin()->create();
        $superadmin = User::factory()->superadmin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('toggleSuspend', $superadmin->id)
            ->assertForbidden();
    }

    public function test_a_suspended_user_cannot_log_in(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasErrors('form.email');

        $this->assertGuest();
    }

    public function test_suspending_a_user_mid_session_logs_them_out_on_their_next_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->get(route('drive.index'))->assertOk();

        $user->forceFill(['suspended_at' => now()])->save();

        $this->get(route('drive.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_bulk_suspend_and_reactivate_affect_only_selected_eligible_users(): void
    {
        $admin = User::factory()->admin()->create();
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $superadmin = User::factory()->superadmin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->set('selected', [$userA->id, $userB->id, $superadmin->id])
            ->call('bulkSuspend')
            ->assertSet('selected', []);

        $this->assertTrue($userA->fresh()->isSuspended());
        $this->assertTrue($userB->fresh()->isSuspended());
        $this->assertFalse($superadmin->fresh()->isSuspended());

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->set('selected', [$userA->id])
            ->call('bulkReactivate');

        $this->assertFalse($userA->fresh()->isSuspended());
        $this->assertTrue($userB->fresh()->isSuspended());
    }

    public function test_bulk_delete_skips_users_the_admin_is_not_allowed_to_delete(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $superadmin = User::factory()->superadmin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->set('selected', [$target->id, $superadmin->id])
            ->call('bulkDelete');

        $this->assertNull(User::find($target->id));
        $this->assertNotNull(User::find($superadmin->id));
    }
}
