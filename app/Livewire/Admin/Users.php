<?php

namespace App\Livewire\Admin;

use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\Folder;
use App\Models\LoginActivity;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class Users extends Component
{
    use WithFileUploads;

    public const IMPORT_MAX_ROWS = 500;

    public const CSV_COLUMNS = ['name', 'email', 'role', 'department', 'job_title', 'phone'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'role', except: '')]
    public string $roleFilter = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = User::ROLE_USER;

    public string $jobTitle = '';

    public string $department = '';

    public string $phone = '';

    /** On create: make them choose their own password when they first sign in. */
    public bool $requirePasswordChange = true;

    /** @var array<int, int> */
    public array $selected = [];

    /** The user shown in the details panel. */
    public ?int $viewingId = null;

    /** A just-created temporary password, shown once in the details panel. */
    public ?string $temporaryPassword = null;

    /** Short confirmation shown in the details panel after an action. */
    public ?string $panelMessage = null;

    public bool $showImportModal = false;

    /** @var TemporaryUploadedFile|null */
    public $importFile = null;

    public bool $importSendResetLinks = true;

    /** @var array{created: int, skipped: array<int, string>, passwords: array<int, array{name: string, email: string, password: string}>}|null */
    public ?array $importResult = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public const STATUSES = [
        'active' => 'Active',
        'suspended' => 'Suspended',
        'never' => 'Never logged in',
        'password' => 'Must change password',
    ];

    #[Computed]
    public function users(): Collection
    {
        $search = trim($this->search);

        return User::query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($query) => $query
                    ->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('department', 'like', $like)
                    ->orWhere('job_title', 'like', $like));
            })
            ->when(in_array($this->roleFilter, User::ROLES, true), fn ($query) => $query->where('role', $this->roleFilter))
            ->when($this->statusFilter === 'active', fn ($query) => $query->whereNull('suspended_at'))
            ->when($this->statusFilter === 'suspended', fn ($query) => $query->whereNotNull('suspended_at'))
            ->when($this->statusFilter === 'never', fn ($query) => $query->whereNull('last_login_at'))
            ->when($this->statusFilter === 'password', fn ($query) => $query->where('must_change_password', true))
            ->orderBy('name')
            ->get()
            ->sortByDesc(fn (User $user) => $user->roleLevel())
            ->values();
    }

    #[Computed]
    public function totalUsers(): int
    {
        return User::count();
    }

    public function isFiltered(): bool
    {
        return trim($this->search) !== '' || $this->roleFilter !== '' || $this->statusFilter !== '';
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'roleFilter', 'statusFilter');
        $this->selected = [];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'roleFilter', 'statusFilter'], true)) {
            $this->selected = [];
        }
    }

    #[Computed]
    public function assignableRoles()
    {
        $policy = app(UserPolicy::class);
        $actor = Auth::user();

        return collect(User::ROLES)->filter(fn ($role) => $policy->assignRole($actor, $role))->values();
    }

    /**
     * Users the current admin is actually allowed to suspend/delete (excludes
     * themselves and, for a plain admin, any superadmin).
     */
    #[Computed]
    public function selectableIds(): array
    {
        return $this->users->filter(fn (User $user) => Gate::allows('suspend', $user))->pluck('id')->all();
    }

    public function openCreate(): void
    {
        Gate::authorize('create', User::class);

        $this->reset('editingId', 'name', 'email', 'password', 'jobTitle', 'department', 'phone');
        $this->role = User::ROLE_USER;
        $this->requirePasswordChange = true;
        $this->resetValidation();
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        $target = User::findOrFail($id);

        Gate::authorize('update', $target);

        $this->editingId = $target->id;
        $this->name = $target->name;
        $this->email = $target->email;
        $this->password = '';
        $this->role = $target->role;
        $this->jobTitle = (string) $target->job_title;
        $this->department = (string) $target->department;
        $this->phone = (string) $target->phone;
        $this->resetValidation();
        $this->showFormModal = true;
    }

    public function save(): void
    {
        $target = $this->editingId ? User::findOrFail($this->editingId) : null;

        Gate::authorize($target ? 'update' : 'create', $target ?? User::class);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target?->id)],
            'password' => [$target ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => ['required', Rule::in(User::ROLES)],
            'jobTitle' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);

        if (! app(UserPolicy::class)->assignRole(Auth::user(), $data['role'])) {
            $this->addError('role', 'You are not allowed to assign this role.');

            return;
        }

        $details = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'job_title' => $data['jobTitle'] ?: null,
            'department' => $data['department'] ?: null,
            'phone' => $data['phone'] ?: null,
        ];

        if ($target) {
            $target->fill($details);

            if (filled($data['password'])) {
                $target->password = Hash::make($data['password']);
            }

            $target->save();
        } else {
            $user = User::create($details + ['password' => Hash::make($data['password'])]);
            $user->forceFill([
                'email_verified_at' => now(),
                'must_change_password' => $this->requirePasswordChange,
            ])->save();
        }

        $this->showFormModal = false;
        unset($this->users, $this->totalUsers, $this->viewingUser);
    }

    public function delete(int $id): void
    {
        $target = User::findOrFail($id);

        Gate::authorize('delete', $target);

        $target->delete();

        if ($this->viewingId === $id) {
            $this->closeUser();
        }

        unset($this->users, $this->totalUsers);
    }

    public function toggleSuspend(int $id): void
    {
        $target = User::findOrFail($id);

        Gate::authorize('suspend', $target);

        $target->isSuspended()
            ? $target->forceFill(['suspended_at' => null, 'suspended_by' => null])->save()
            : $target->forceFill(['suspended_at' => now(), 'suspended_by' => Auth::id()])->save();

        unset($this->users, $this->viewingUser);
    }

    // ---- Details panel ----------------------------------------------------

    public function viewUser(int $id): void
    {
        User::findOrFail($id);

        $this->viewingId = $id;
        $this->reset('temporaryPassword', 'panelMessage');
    }

    public function closeUser(): void
    {
        $this->reset('viewingId', 'temporaryPassword', 'panelMessage');
    }

    #[Computed]
    public function viewingUser(): ?User
    {
        return $this->viewingId ? User::with('teams')->find($this->viewingId) : null;
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function viewingDetails(): array
    {
        $user = $this->viewingUser;

        if (! $user) {
            return [];
        }

        return [
            'documents' => Document::where('user_id', $user->id)->count(),
            'folders' => Folder::where('user_id', $user->id)->count(),
            'sessions' => $this->usesDatabaseSessions()
                ? DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->count()
                : null,
            'activity' => DocumentActivity::where('user_id', $user->id)->latest()->limit(8)->get(),
            'logins' => LoginActivity::where('user_id', $user->id)->latest()->limit(5)->get(),
        ];
    }

    /** End every session the user has, on every device, including "remember me". */
    public function signOutEverywhere(int $id): void
    {
        $target = $this->authorizedTarget($id);

        if ($this->usesDatabaseSessions()) {
            DB::table(config('session.table', 'sessions'))->where('user_id', $target->id)->delete();
        }

        $target->forceFill(['remember_token' => Str::random(60)])->save();

        $this->panelMessage = "{$target->name} has been signed out on all devices.";
        unset($this->viewingDetails);
    }

    /** For someone who lost their authenticator app: they can sign in with just their password again. */
    public function resetTwoFactor(int $id): void
    {
        $target = $this->authorizedTarget($id);

        $target->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->panelMessage = "Two-factor login was turned off for {$target->name}. They can set it up again from their profile.";
        unset($this->viewingUser);
    }

    public function sendPasswordReset(int $id): void
    {
        $target = $this->authorizedTarget($id);

        $status = Password::broker()->sendResetLink(['email' => $target->email]);

        $this->panelMessage = $status === Password::RESET_LINK_SENT
            ? "A password reset link was emailed to {$target->email}."
            : __($status);
    }

    /**
     * Replace the password with a random one to pass on to them, and make them choose
     * their own when they sign in with it.
     */
    public function createTemporaryPassword(int $id): void
    {
        $target = $this->authorizedTarget($id);

        $password = self::randomPassword();

        $target->forceFill([
            'password' => Hash::make($password),
            'must_change_password' => true,
        ])->save();

        $this->temporaryPassword = $password;
        $this->panelMessage = null;
        unset($this->users, $this->viewingUser);
    }

    public function toggleRequirePasswordChange(int $id): void
    {
        $target = $this->authorizedTarget($id);

        $target->forceFill(['must_change_password' => ! $target->must_change_password])->save();

        $this->panelMessage = $target->must_change_password
            ? "{$target->name} will be asked to choose a new password next time they use the app."
            : "{$target->name} no longer has to change their password.";
        unset($this->users, $this->viewingUser);
    }

    protected function authorizedTarget(int $id): User
    {
        $target = User::findOrFail($id);

        Gate::authorize('update', $target);

        return $target;
    }

    protected function usesDatabaseSessions(): bool
    {
        return config('session.driver') === 'database';
    }

    /** Easy to read out or type: no look-alike characters (0/O, 1/l/I). */
    public static function randomPassword(int $length = 12): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $password;
    }

    // ---- Export / import --------------------------------------------------

    public function exportCsv(): StreamedResponse
    {
        Gate::authorize('viewAny', User::class);

        $users = $this->users;

        return response()->streamDownload(function () use ($users) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names with accents correctly
            fputcsv($out, [...self::CSV_COLUMNS, 'status', 'must_change_password', 'two_factor', 'last_login_at', 'created_at']);

            foreach ($users as $user) {
                fputcsv($out, array_map(self::csvSafe(...), [
                    $user->name,
                    $user->email,
                    $user->role,
                    $user->department,
                    $user->job_title,
                    $user->phone,
                    $user->isSuspended() ? 'suspended' : 'active',
                    $user->must_change_password ? 'yes' : 'no',
                    $user->hasEnabledTwoFactorAuthentication() ? 'on' : 'off',
                    $user->last_login_at?->toDateTimeString(),
                    $user->created_at?->toDateTimeString(),
                ]));
            }

            fclose($out);
        }, 'users-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function downloadTemplate(): StreamedResponse
    {
        Gate::authorize('create', User::class);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::CSV_COLUMNS);
            fputcsv($out, ['Nur Aisyah', 'aisyah@example.com', 'staff', 'Quality', 'QA Executive', '']);
            fclose($out);
        }, 'users-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stop spreadsheet apps from running a cell as a formula. */
    protected static function csvSafe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }

    public function openImport(): void
    {
        Gate::authorize('create', User::class);

        $this->reset('importFile', 'importResult');
        $this->importSendResetLinks = true;
        $this->resetValidation();
        $this->showImportModal = true;
    }

    public function closeImport(): void
    {
        $this->reset('importFile', 'importResult', 'showImportModal');
    }

    /**
     * Add users from a CSV file with a header row. Rows whose email already has an
     * account are skipped, never changed. New users get a random password and must
     * choose their own: either from an emailed reset link, or by signing in with
     * the temporary password shown once here.
     */
    public function import(): void
    {
        Gate::authorize('create', User::class);

        $this->validate(['importFile' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);

        $handle = fopen($this->importFile->getRealPath(), 'r');
        $header = fgetcsv($handle) ?: [];
        $header = array_map(fn ($cell) => Str::of((string) $cell)->replace("\xEF\xBB\xBF", '')->trim()->lower()->replace(' ', '_')->toString(), $header);

        if (! in_array('name', $header, true) || ! in_array('email', $header, true)) {
            fclose($handle);
            $this->addError('importFile', 'The first row must be a header with at least "name" and "email" columns.');

            return;
        }

        $roles = $this->assignableRoles->all();
        $result = ['created' => 0, 'skipped' => [], 'passwords' => []];
        $line = 1;

        while (($cells = fgetcsv($handle)) !== false) {
            $line++;

            if ($cells === [null] || trim(implode('', $cells)) === '') {
                continue;
            }

            if ($line - 1 > self::IMPORT_MAX_ROWS) {
                $result['skipped'][] = 'Stopped after '.self::IMPORT_MAX_ROWS.' rows. Import the rest in another file.';
                break;
            }

            $row = [];
            foreach ($header as $index => $column) {
                $row[$column] = trim((string) ($cells[$index] ?? ''));
            }

            $row['role'] = $this->roleFromCsv($row['role'] ?? '');

            $validator = Validator::make($row, [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'role' => ['required', Rule::in($roles)],
                'department' => ['nullable', 'string', 'max:255'],
                'job_title' => ['nullable', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50'],
            ], ['role.in' => 'The role is not one you can assign.', 'role.required' => 'The role is not recognised.']);

            if ($validator->fails()) {
                $result['skipped'][] = "Row {$line}: ".$validator->errors()->first();

                continue;
            }

            if (User::whereRaw('LOWER(email) = ?', [Str::lower($row['email'])])->exists()) {
                $result['skipped'][] = "Row {$line}: {$row['email']} already has an account.";

                continue;
            }

            $password = self::randomPassword();
            $user = User::create([
                'name' => $row['name'],
                'email' => $row['email'],
                'role' => $row['role'],
                'department' => ($row['department'] ?? '') ?: null,
                'job_title' => ($row['job_title'] ?? '') ?: null,
                'phone' => ($row['phone'] ?? '') ?: null,
                'password' => Hash::make($password),
            ]);
            $user->forceFill(['email_verified_at' => now(), 'must_change_password' => true])->save();
            $result['created']++;

            if ($this->importSendResetLinks) {
                Password::broker()->sendResetLink(['email' => $user->email]);
            } else {
                $result['passwords'][] = ['name' => $user->name, 'email' => $user->email, 'password' => $password];
            }
        }

        fclose($handle);

        $this->importResult = $result;
        $this->importFile = null;
        unset($this->users, $this->totalUsers);
    }

    /** Accepts the role key ("staff") or its label ("Staff", "Super admin"); blank means User. */
    protected function roleFromCsv(string $value): string
    {
        $value = Str::lower(trim($value));

        if ($value === '') {
            return User::ROLE_USER;
        }

        foreach (User::ROLES as $role) {
            if ($value === $role || $value === Str::lower(User::roleLabel($role)) || str_replace(' ', '', $value) === $role) {
                return $role;
            }
        }

        return '';
    }

    // ---- Selection --------------------------------------------------------

    public function toggleSelected(int $id): void
    {
        if (($index = array_search($id, $this->selected, true)) !== false) {
            array_splice($this->selected, $index, 1);
        } else {
            $this->selected[] = $id;
        }
    }

    public function toggleSelectAll(): void
    {
        $allIds = $this->selectableIds;

        $this->selected = count($this->selected) >= count($allIds) ? [] : $allIds;
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function bulkSuspend(): void
    {
        foreach ($this->selected as $id) {
            $target = User::find($id);

            if ($target && Gate::allows('suspend', $target) && ! $target->isSuspended()) {
                $target->forceFill(['suspended_at' => now(), 'suspended_by' => Auth::id()])->save();
            }
        }

        $this->selected = [];
        unset($this->users);
    }

    public function bulkReactivate(): void
    {
        foreach ($this->selected as $id) {
            $target = User::find($id);

            if ($target && Gate::allows('suspend', $target) && $target->isSuspended()) {
                $target->forceFill(['suspended_at' => null, 'suspended_by' => null])->save();
            }
        }

        $this->selected = [];
        unset($this->users);
    }

    public function bulkDelete(): void
    {
        foreach ($this->selected as $id) {
            $target = User::find($id);

            if ($target && Gate::allows('delete', $target)) {
                $target->delete();
            }
        }

        $this->selected = [];
        unset($this->users, $this->totalUsers);
    }

    public function render()
    {
        return view('livewire.admin.users');
    }
}
