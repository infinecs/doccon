<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Users;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
        $manager = User::factory()->manager()->create();

        Livewire::actingAs($manager)->test(Users::class)->assertForbidden();
    }

    public function test_an_admin_can_create_a_user(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('openCreate')
            ->set('name', 'New Person')
            ->set('email', 'new.person@example.com')
            ->set('password', 'password123')
            ->set('role', 'staff')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'new.person@example.com',
            'role' => 'staff',
        ]);
    }

    public function test_an_admin_cannot_create_a_superadmin(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('openCreate')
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
        $target = User::factory()->staff()->create();

        Livewire::actingAs($superadmin)
            ->test(Users::class)
            ->call('openEdit', $target->id)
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
            ->test(Users::class)
            ->call('openEdit', $superadmin->id)
            ->assertForbidden();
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
}
