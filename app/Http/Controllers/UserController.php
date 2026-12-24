<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PantheonUserLinks;
use App\Services\Production\PantheonProductionSource;
use App\Support\CustomRoles;
use App\Support\UserDeviceHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $users = User::all();
        $assignedUsers = $users->filter(fn (User $user) => $user->getAttribute('company_id') !== null);
        if ($assignedUsers->isNotEmpty()) {
            $assignedUsers->load('company');
        }
        $users = $users->filter(fn (User $user) => $user->canAccessApplication('enalog'))->values();
        $roleOptions = $this->roleOptions();
        $canManageRoles = auth()->user()->canManageRoles();
        
        // Prepare data for DataTables
        $viewer = auth()->user();
        $usersData = $users->map(function($user) use ($viewer) {
            return [
                $user->name,
                $user->username,
                trim((string) ($user->email ?? '')) !== '' ? $user->email : '-',
                $user->role,
                $user->created_at?->format('d.m.Y') ?? '-',
                $user->id,
                $viewer->canManageCncAccess() && !$viewer->is($user) && !$user->isEnalogSuperadmin() && !$user->hasRole(User::ROLE_SUPPLIER),
            ];
        });
        
        return view('content.apps.user.app-user-list', compact('users', 'usersData', 'roleOptions', 'canManageRoles'));
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('content.apps.user.app-user-create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $canManageRoles = $request->user()->canManageRoles();
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'username' => [
                'required',
                'string',
                'max:255',
                Rule::unique($this->usersTableForValidation(), 'username'),
            ],
            'email' => [
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique($this->usersTableForValidation(), 'email'),
            ],
            'password' => 'required|string|min:6|confirmed',
            'role' => $canManageRoles ? ['required', Rule::in($this->availableRoles())] : ['nullable', Rule::in([User::ROLE_USER])],
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        if (User::isRoleManagerUsername($request->username)) {
            return back()->withErrors(['username' => 'Ovo korisničko ime je rezervisano.'])->withInput();
        }

        try {
            User::create([
                'name' => $request->name,
                'username' => $request->username,
                'email' => $request->input('email'),
                'password' => Hash::make($request->password),
                'role' => $canManageRoles ? $request->role : User::ROLE_USER,
            ]);

            return redirect()->route('app-user-list')
                ->with('success', 'Korisnik je uspješno kreiran.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Greška pri kreiranju korisnika. Molimo pokušajte ponovo.');
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        return $this->viewAccount($id);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $user = $this->enalogUser($id);
        $roleOptions = $this->roleOptions();
        $canManageRoles = auth()->user()->canManageRoles();
        return view('content.apps.user.app-user-edit', compact('user', 'roleOptions', 'canManageRoles'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $viewer = $request->user();
        abort_unless($viewer->isAdmin() || $viewer->canManageRoles() || $viewer->customRoleCanSeeAny(['app-user-list']), 403);
        $user = $this->enalogUser($id);
        $canManageRoles = $request->user()->canManageRoles();
        if ($user->canManageRoles() && (!$canManageRoles || $request->name !== $user->name || $request->username !== $user->username)) {
            abort(403);
        }
        if (User::isRoleManagerUsername($request->username) && $request->username !== $user->username) {
            return back()->withErrors(['username' => 'Ovo korisničko ime je rezervisano.'])->withInput();
        }
        if (!$canManageRoles && $request->has('role') && $request->role !== $user->role) {
            abort(403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'username' => [
                'required',
                'string',
                'max:255',
                Rule::unique($this->usersTableForValidation(), 'username')->ignore($id),
            ],
            'email' => [
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique($this->usersTableForValidation(), 'email')->ignore($id),
            ],
            'role' => $canManageRoles ? ['required', Rule::in($this->availableRoles())] : ['nullable'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            $user->update([
                'name' => $request->name,
                'username' => $request->username,
                'email' => $request->input('email'),
                'role' => $canManageRoles ? $request->role : $user->role,
            ]);

            return redirect()->route('app-user-list')
                ->with('success', 'Korisnik je uspješno ažuriran.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Greška pri ažuriranju korisnika. Molimo pokušajte ponovo.');
        }
    }

    public function updateRole(Request $request, string $id)
    {
        abort_unless($request->user()->canManageRoles(), 403);

        $user = $this->enalogUser($id);
        $data = $request->validate([
            'role' => ['required', Rule::in($this->availableRoles())],
        ]);

        $user->update(['role' => $data['role']]);

        return redirect()->route('app-user-list')
            ->with('success', 'Uloga korisnika je uspješno promijenjena.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $user = $this->enalogUser($id);
        abort_if($user->canManageRoles(), 403);
        try {
            $user->delete();

            return redirect()->route('app-user-list')
                ->with('success', 'Korisnik je uspješno obrisan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Greška pri brisanju korisnika. Molimo pokušajte ponovo.');
        }
    }

    /**
     * Show user account view
     */
    public function viewAccount(string $id)
    {
        $viewer = auth()->user();
        if ((string) $viewer->getKey() === $id) {
            return $this->renderProfile($viewer, true);
        }
        abort_unless($viewer->isAdmin() || $viewer->canManageRoles() || $viewer->customRoleCanSeeAny(['app-user-list']), 403);
        return $this->renderProfile($this->enalogUser($id), false);
    }

    public function profile(Request $request)
    {
        $user = $request->user('web');
        abort_unless($user->canAccessApplication('enalog'), 403);
        return $this->renderProfile($user, true);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user('web');
        abort_unless($user->canAccessApplication('enalog'), 403);
        $data = $request->validate(['name' => 'required|string|max:100']);
        abort_if($user->canManageRoles(), 403);
        $user->update(['name' => $data['name']]);
        return redirect()->route('profile.show')->with('success', __('profile.saved', [], 'bs'));
    }

    public function pantheonProfile(Request $request, string $id, PantheonProductionSource $source, PantheonUserLinks $links)
    {
        $viewer = $request->user('web');
        $canEdit = $viewer->isEnalogSuperadmin();
        abort_unless($canEdit || (string) $viewer->getKey() === $id, 403);
        $user = $this->enalogUser($id);
        $database = $source->connection();
        $accounts = $links->activeUsers($database);
        $automatic = $links->automatic($user, $accounts);
        $manual = $links->manual($database, $user);
        $account = $accounts->first(fn ($row) => (int) $row->anUserId === ($automatic ?? $manual));
        $format = fn ($row) => ['id' => (int) $row->anUserId, 'name' => trim((string) $row->acTitle), 'username' => trim((string) $row->acUserId)];

        return response()->json([
            'linked' => $account ? $format($account) : null,
            'automatic' => $automatic !== null,
            'editable' => $canEdit && $automatic === null,
            'accounts' => $canEdit && $automatic === null ? $accounts->map($format)->values() : [],
        ]);
    }

    public function updatePantheonProfile(Request $request, string $id, PantheonProductionSource $source, PantheonUserLinks $links)
    {
        $viewer = $request->user('web');
        abort_unless($viewer->isEnalogSuperadmin(), 403);
        $user = $this->enalogUser($id);
        $accountId = (int) $request->validate(['pantheon_user_id' => 'required|integer|min:1'])['pantheon_user_id'];
        $database = $source->connection();
        $accounts = $links->activeUsers($database);
        abort_if($links->automatic($user, $accounts) !== null, 409, 'Račun je već automatski povezan.');
        abort_unless($accounts->contains(fn ($row) => (int) $row->anUserId === $accountId), 422, 'Odaberite aktivnog Pantheon korisnika.');
        $links->save($database, $user, $accountId);

        return response()->noContent();
    }

    private function renderProfile(User $user, bool $ownProfile)
    {
        $roleOptions = $ownProfile
            ? array_merge(CustomRoles::BUILTIN, array_map(fn (array $role) => $role['name'], app(CustomRoles::class)->all()))
            : $this->roleOptions();
        foreach (CustomRoles::BUILTIN as $key => $label) {
            $roleOptions[$key] = __('profile.roles.' . $key, [], 'bs');
        }
        $canManageRoles = !$ownProfile && auth()->user()->canManageRoles();
        $fullProfile = $ownProfile || auth()->user()->username === 'qla.dev';
        $tab = request()->query('tab', 'account');
        if ($tab === 'billing') {
            return redirect()->route($ownProfile ? 'profile.show' : 'app-user-view-account', $ownProfile ? [] : ['id' => $user->id]);
        }
        abort_unless(in_array($tab, ['account', 'security', 'notifications', 'connections'], true), 404);
        abort_if(!$fullProfile && $tab !== 'account', 403);
        $recentDevices = $fullProfile ? app(UserDeviceHistory::class)->recent($user) : [];
        $socialChallenge = null;
        if ($ownProfile && $user->isEnalogSuperadmin() && (config('services.google.web_client_id') || config('services.apple.web_client_id'))) {
            $challenge = session('profile.social_challenge');
            if (($challenge['user'] ?? null) !== $user->getKey() || ($challenge['expires'] ?? 0) <= time()) {
                $challenge = ['user' => $user->getKey(), 'nonce' => \Illuminate\Support\Str::random(48), 'expires' => time() + 900];
                session()->put('profile.social_challenge', $challenge);
            }
            $socialChallenge = $challenge['nonce'];
        }
        return view('content.apps.user.app-user-view-account', compact('user', 'roleOptions', 'canManageRoles', 'ownProfile', 'fullProfile', 'tab', 'recentDevices', 'socialChallenge'));
    }

    private function enalogUser(string $id): User
    {
        $user = User::findOrFail($id);
        abort_unless($user->canAccessApplication('enalog'), 404);

        return $user;
    }

    private function usersTableForValidation(): string
    {
        $userModel = new User();
        $connection = $userModel->getConnectionName();
        $table = $userModel->getTable();

        if (is_string($connection) && $connection !== '') {
            return $connection . '.' . $table;
        }

        return $table;
    }

    private function availableRoles(): array
    {
        return array_keys($this->roleOptions());
    }

    private function roleOptions(): array
    {
        $known = array_merge([
            User::ROLE_ADMIN => 'Admin',
            User::ROLE_USER => 'Korisnik',
            User::ROLE_KONTROLA => 'Kontrola',
            User::ROLE_BRAVARIJA => 'Bravarija',
            User::ROLE_PROIZVODNJA => 'Proizvodnja',
            User::ROLE_SUPPLIER => 'Dobavljač',
        ], array_map(fn (array $role) => $role['name'], app(CustomRoles::class)->all()));

        foreach (User::whereNotNull('role')->distinct()->pluck('role') as $role) {
            if ($role !== '' && !isset($known[$role])) {
                $known[$role] = ucfirst($role);
            }
        }

        return $known;
    }
}
