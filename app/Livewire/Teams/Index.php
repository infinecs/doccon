<?php

namespace App\Livewire\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Index extends Component
{
    public bool $showCreateModal = false;

    public string $newTeamName = '';

    public ?int $managingTeamId = null;

    public string $newMemberId = '';

    #[Computed]
    public function teams()
    {
        return Team::query()->withCount('members')->with('creator')->orderBy('name')->get();
    }

    #[Computed]
    public function managingTeam(): ?Team
    {
        return $this->managingTeamId ? Team::with('members')->find($this->managingTeamId) : null;
    }

    #[Computed]
    public function allUsers()
    {
        return User::query()->orderBy('name')->get();
    }

    public function createTeam(): void
    {
        $data = $this->validate([
            'newTeamName' => ['required', 'string', 'max:255'],
        ]);

        $team = Team::create([
            'name' => $data['newTeamName'],
            'created_by' => Auth::id(),
        ]);

        $team->members()->attach(Auth::id());

        $this->reset('newTeamName', 'showCreateModal');
        unset($this->teams);
    }

    public function manage(int $id): void
    {
        $team = Team::findOrFail($id);

        Gate::authorize('manage', $team);

        $this->managingTeamId = $id;
        $this->newMemberId = '';
    }

    public function closeManage(): void
    {
        $this->managingTeamId = null;
    }

    public function addMember(): void
    {
        $team = Team::findOrFail($this->managingTeamId);

        Gate::authorize('manage', $team);

        if ($this->newMemberId !== '') {
            $team->members()->syncWithoutDetaching([(int) $this->newMemberId]);
        }

        $this->newMemberId = '';
        unset($this->managingTeam, $this->teams);
    }

    public function removeMember(int $userId): void
    {
        $team = Team::findOrFail($this->managingTeamId);

        Gate::authorize('manage', $team);

        $team->members()->detach($userId);

        unset($this->managingTeam, $this->teams);
    }

    public function deleteTeam(int $id): void
    {
        $team = Team::findOrFail($id);

        Gate::authorize('manage', $team);

        $team->delete();

        if ($this->managingTeamId === $id) {
            $this->managingTeamId = null;
        }

        unset($this->teams);
    }

    public function render()
    {
        return view('livewire.teams.index');
    }
}
