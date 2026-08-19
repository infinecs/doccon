<?php

namespace Tests\Feature\Teams;

use App\Livewire\Teams\Index as TeamsIndex;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_any_authenticated_user_can_create_a_team(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TeamsIndex::class)
            ->set('newTeamName', 'Finance')
            ->call('createTeam')
            ->assertHasNoErrors();

        $team = Team::sole();
        $this->assertSame('Finance', $team->name);
        $this->assertSame($user->id, $team->created_by);
        $this->assertTrue($team->members->contains($user));
    }

    public function test_the_creator_can_add_and_remove_members(): void
    {
        $creator = User::factory()->create();
        $person = User::factory()->create();

        $team = Team::factory()->for($creator, 'creator')->create();
        $team->members()->attach($creator);

        Livewire::actingAs($creator)
            ->test(TeamsIndex::class)
            ->call('manage', $team->id)
            ->set('newMemberId', (string) $person->id)
            ->call('addMember')
            ->assertHasNoErrors();

        $this->assertTrue($team->members()->where('user_id', $person->id)->exists());

        Livewire::actingAs($creator)
            ->test(TeamsIndex::class)
            ->call('manage', $team->id)
            ->call('removeMember', $person->id);

        $this->assertFalse($team->members()->where('user_id', $person->id)->exists());
    }

    public function test_a_non_creator_non_admin_cannot_manage_the_team(): void
    {
        $creator = User::factory()->create();
        $stranger = User::factory()->create();

        $team = Team::factory()->for($creator, 'creator')->create();

        Livewire::actingAs($stranger)
            ->test(TeamsIndex::class)
            ->call('manage', $team->id)
            ->assertForbidden();
    }

    public function test_an_admin_can_manage_any_team(): void
    {
        $creator = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $team = Team::factory()->for($creator, 'creator')->create();

        Livewire::actingAs($admin)
            ->test(TeamsIndex::class)
            ->call('manage', $team->id)
            ->assertSet('managingTeamId', $team->id);
    }
}
