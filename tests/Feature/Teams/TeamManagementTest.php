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

    public function test_only_admins_can_create_a_team(): void
    {
        foreach ([User::factory()->create(), User::factory()->approver()->create()] as $person) {
            Livewire::actingAs($person)->test(TeamsIndex::class)->assertDontSee('New Team')->set('newTeamName', 'Mine')->call('createTeam')->assertForbidden();
        }

        $user = User::factory()->admin()->create();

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

    public function test_an_admin_can_add_and_remove_members(): void
    {
        $creator = User::factory()->admin()->create();
        $person = User::factory()->create();

        $team = Team::factory()->for($creator, 'creator')->create();
        $team->members()->attach($creator);

        Livewire::actingAs($creator)
            ->test(TeamsIndex::class)
            ->call('manage', $team->id)
            ->call('addMember', $person->id)
            ->assertHasNoErrors();

        $this->assertTrue($team->members()->where('user_id', $person->id)->exists());

        Livewire::actingAs($creator)
            ->test(TeamsIndex::class)
            ->call('manage', $team->id)
            ->call('removeMember', $person->id);

        $this->assertFalse($team->members()->where('user_id', $person->id)->exists());
    }

    public function test_nobody_but_an_admin_can_manage_a_team_not_even_its_owner(): void
    {
        $creator = User::factory()->create();
        $stranger = User::factory()->create();

        $team = Team::factory()->for($creator, 'creator')->create();

        foreach ([$stranger, $creator] as $person) {
            Livewire::actingAs($person)
                ->test(TeamsIndex::class)
                ->call('manage', $team->id)
                ->assertForbidden();
        }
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

    public function test_deleting_the_owner_does_not_delete_the_team(): void
    {
        $creator = User::factory()->create();
        $team = Team::factory()->for($creator, 'creator')->create();
        $team->members()->attach($creator);

        $creator->delete();

        $team->refresh();
        $this->assertNotNull($team);
        $this->assertNull($team->created_by);
    }

    public function test_an_admin_can_rename_a_team_and_duplicate_names_are_rejected(): void
    {
        $owner = User::factory()->admin()->create();
        $team = Team::factory()->for($owner, 'creator')->create(['name' => 'Original']);
        Team::factory()->create(['name' => 'Taken']);

        Livewire::actingAs($owner)
            ->test(TeamsIndex::class)
            ->call('openEditTeam', $team->id)
            ->set('editTeamName', 'Taken')
            ->call('updateTeam')
            ->assertHasErrors('editTeamName');

        $this->assertSame('Original', $team->fresh()->name);

        Livewire::actingAs($owner)
            ->test(TeamsIndex::class)
            ->call('openEditTeam', $team->id)
            ->set('editTeamName', 'Renamed')
            ->set('editTeamDescription', 'A new description')
            ->call('updateTeam')
            ->assertHasNoErrors();

        $team->refresh();
        $this->assertSame('Renamed', $team->name);
        $this->assertSame('A new description', $team->description);
    }

    public function test_an_admin_can_transfer_ownership_to_another_member(): void
    {
        $owner = User::factory()->admin()->create();
        $newOwner = User::factory()->create();

        $team = Team::factory()->for($owner, 'creator')->create();
        $team->members()->attach([$owner->id, $newOwner->id]);

        Livewire::actingAs($owner)
            ->test(TeamsIndex::class)
            ->call('manage', $team->id)
            ->call('transferOwnership', $newOwner->id)
            ->assertHasNoErrors();

        $this->assertSame($newOwner->id, $team->fresh()->created_by);
    }

    public function test_a_member_can_leave_a_team_but_the_owner_must_transfer_first(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $team = Team::factory()->for($owner, 'creator')->create();
        $team->members()->attach([$owner->id, $member->id]);

        Livewire::actingAs($member)
            ->test(TeamsIndex::class)
            ->call('leaveTeam', $team->id);

        $this->assertFalse($team->members()->where('user_id', $member->id)->exists());

        Livewire::actingAs($owner)
            ->test(TeamsIndex::class)
            ->call('leaveTeam', $team->id)
            ->assertHasErrors('leave');

        $this->assertTrue($team->members()->where('user_id', $owner->id)->exists());
    }
}
