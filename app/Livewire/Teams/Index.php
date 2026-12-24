<?php

namespace App\Livewire\Teams;

use App\Models\FolderPermission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Index extends Component
{
    public bool $showCreateModal = false;

    public string $newTeamName = '';

    public string $newTeamDescription = '';

    public string $teamSearch = '';

    public ?int $managingTeamId = null;

    public ?int $editingTeamId = null;

    public string $editTeamName = '';

    public string $editTeamDescription = '';

    public string $memberSearch = '';

    #[Computed]
    public function teams()
    {
        $user = Auth::user();

        return Team::query()
            ->withCount('members')
            ->with(['creator', 'members:id'])
            ->when($this->teamSearch !== '', fn ($query) => $query->where('name', 'like', '%'.$this->teamSearch.'%'))
            ->orderBy('name')
            ->get()
            ->each(function (Team $team) use ($user) {
                $team->is_member = $team->members->contains('id', $user->id);
                $team->is_owner = $team->isOwnedBy($user);
                $team->can_manage = Gate::allows('manage', $team);
            });
    }

    #[Computed]
    public function managingTeam(): ?Team
    {
        return $this->managingTeamId
            ? Team::with(['members', 'creator'])->find($this->managingTeamId)
            : null;
    }

    #[Computed]
    public function managingTeamFolderPermissions()
    {
        return $this->managingTeamId
            ? FolderPermission::where('team_id', $this->managingTeamId)->with('folder')->get()
            : collect();
    }

    #[Computed]
    public function memberCandidates()
    {
        $existingIds = $this->managingTeam?->members->pluck('id')->all() ?? [];

        return User::query()
            ->whereNotIn('id', $existingIds)
            ->when($this->memberSearch !== '', fn ($query) => $query->where(function ($query) {
                $query->where('name', 'like', '%'.$this->memberSearch.'%')
                    ->orWhere('email', 'like', '%'.$this->memberSearch.'%');
            }))
            ->orderBy('name')
            ->limit(20)
            ->get();
    }

    #[Computed]
    public function transferCandidates()
    {
        $team = $this->managingTeam;

        return $team
            ? $team->members->where('id', '!=', $team->created_by)->values()
            : collect();
    }

    public function createTeam(): void
    {
        Gate::authorize('create', Team::class);

        $data = $this->validate([
            'newTeamName' => ['required', 'string', 'max:255', 'unique:teams,name'],
            'newTeamDescription' => ['nullable', 'string', 'max:1000'],
        ]);

        $team = Team::create([
            'name' => $data['newTeamName'],
            'description' => $data['newTeamDescription'] ?: null,
            'created_by' => Auth::id(),
        ]);

        $team->members()->attach(Auth::id());

        $this->reset('newTeamName', 'newTeamDescription', 'showCreateModal');
        unset($this->teams);
    }

    public function manage(int $id): void
    {
        $team = Team::findOrFail($id);

        Gate::authorize('manage', $team);

        $this->managingTeamId = $id;
        $this->memberSearch = '';
        unset($this->managingTeamFolderPermissions, $this->memberCandidates, $this->transferCandidates);
    }

    public function closeManage(): void
    {
        $this->managingTeamId = null;
    }

    public function openEditTeam(int $id): void
    {
        $team = Team::findOrFail($id);

        Gate::authorize('manage', $team);

        $this->editingTeamId = $id;
        $this->editTeamName = $team->name;
        $this->editTeamDescription = $team->description ?? '';
    }

    public function closeEditTeam(): void
    {
        $this->editingTeamId = null;
    }

    public function updateTeam(): void
    {
        $team = Team::findOrFail($this->editingTeamId);

        Gate::authorize('manage', $team);

        $data = $this->validate([
            'editTeamName' => ['required', 'string', 'max:255', Rule::unique('teams', 'name')->ignore($team->id)],
            'editTeamDescription' => ['nullable', 'string', 'max:1000'],
        ]);

        $team->update([
            'name' => $data['editTeamName'],
            'description' => $data['editTeamDescription'] ?: null,
        ]);

        $this->editingTeamId = null;
        unset($this->teams, $this->managingTeam);
    }

    public function addMember(int $userId): void
    {
        $team = Team::findOrFail($this->managingTeamId);

        Gate::authorize('manage', $team);

        $team->members()->syncWithoutDetaching([$userId]);

        $this->memberSearch = '';
        unset($this->managingTeam, $this->teams, $this->memberCandidates, $this->transferCandidates);
    }

    public function removeMember(int $userId): void
    {
        $team = Team::findOrFail($this->managingTeamId);

        Gate::authorize('manage', $team);

        if ($userId === $team->created_by) {
            $this->addError('member', 'Transfer ownership before removing the owner from the team.');

            return;
        }

        $team->members()->detach($userId);
        unset($this->managingTeam, $this->teams, $this->memberCandidates, $this->transferCandidates);
    }

    public function transferOwnership(int $newOwnerId): void
    {
        $team = Team::findOrFail($this->managingTeamId);

        Gate::authorize('manage', $team);

        $newOwner = User::findOrFail($newOwnerId);
        $team->members()->syncWithoutDetaching([$newOwner->id]);
        $team->update(['created_by' => $newOwner->id]);

        unset($this->managingTeam, $this->teams, $this->transferCandidates);
    }

    public function leaveTeam(int $id): void
    {
        $team = Team::findOrFail($id);
        $userId = Auth::id();

        if ($team->created_by === $userId) {
            $this->addError('leave', 'Transfer ownership to someone else before leaving this team.');

            return;
        }

        $team->members()->detach($userId);
        unset($this->teams, $this->managingTeam);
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
