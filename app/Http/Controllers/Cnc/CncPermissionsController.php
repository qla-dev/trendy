<?php

namespace App\Http\Controllers\Cnc;

use App\Http\Controllers\Controller;
use App\Models\Cnc\CncUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CncPermissionsController extends Controller
{
    public function edit(Request $request, User $user)
    {
        $this->authorizeManagement($request, $user);
        $available = CncUser::supportsAccountLinking();
        $profile = $available ? $user->cncProfile()->first() : null;
        $unlinkedProfiles = $available && !$profile
            ? CncUser::whereNull('enalog_user_id')->where('role', 'kalkulant')->orderBy('ime_prezime')->get(['id', 'ime_prezime', 'email'])
            : collect();

        return view('content.apps.user.app-user-permissions', compact('user', 'available', 'profile', 'unlinkedProfiles'));
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeManagement($request, $user);
        abort_unless(CncUser::supportsAccountLinking(), 503, 'CNC povezivanje trenutno nije dostupno.');
        $input = $request->validate(['enabled' => 'required|boolean', 'cnc_profile_id' => 'nullable|integer|min:1']);

        $user->getConnection()->transaction(function () use ($user, $input, $request) {
            $account = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());
            $this->authorizeManagement($request, $account);
            $profile = $account->cncProfile()->lockForUpdate()->first();
            abort_if($profile?->isAdmin(), 403, 'Administratorski CNC profil je zaštićen.');
            $enabled = (bool) $input['enabled'];
            $selectedId = $input['cnc_profile_id'] ?? null;

            if ($profile) {
                if ($selectedId) {
                    throw ValidationException::withMessages(['cnc_profile_id' => 'Korisnik već ima povezani CNC profil.']);
                }
                $profile->update(['aktivan' => $enabled]);
            } elseif ($enabled && $selectedId) {
                $selected = CncUser::whereNull('enalog_user_id')->where('role', 'kalkulant')->lockForUpdate()->find($selectedId);
                if (!$selected) {
                    throw ValidationException::withMessages(['cnc_profile_id' => 'Odabrani CNC profil više nije dostupan za povezivanje.']);
                }
                $selected->update(['enalog_user_id' => $account->id, 'aktivan' => true]);
            } elseif ($enabled) {
                CncUser::grantFor($account, ['quotes' => ['view' => true]]);
            }
        });

        return redirect()->route('app-user-permissions', $user)->with('status', 'CNC permisije su sačuvane.');
    }

    private function authorizeManagement(Request $request, User $user): void
    {
        $actor = $request->user('web');
        abort_unless($actor?->canManageCncAccess() && !$actor->is($user) && !$user->isEnalogSuperadmin(), 403);
        abort_unless($user->canAccessApplication('enalog') && !$user->hasRole(User::ROLE_SUPPLIER), 404);
    }
}
