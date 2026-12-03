<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\Alkus\CsvExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserDirectoryController extends Controller
{
    public function __invoke(Request $request)
    {
        $rolloutReady = $this->access();
        $roles = $rolloutReady ? $this->members()->distinct()->orderBy('role')->pluck('role')->filter()->values() : [];
        $users = $rolloutReady
            ? $this->filteredMembers($request)->simplePaginate(40, ['id', 'name', 'username', 'email', 'role'])
            : null;

        return response()->json([
            'rolloutReady' => $rolloutReady,
            'users' => $users?->items() ?? [],
            'roles' => $roles,
            'page' => $users?->currentPage() ?? 1,
            'hasMore' => $users?->hasMorePages() ?? false,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, CsvExport $csv)
    {
        abort_unless($this->access(), 422, 'Imenik kompanija još nije spreman za izvoz.');
        $rows = $this->filteredMembers($request)->limit(10001)->get(['name', 'username', 'email', 'role']);
        abort_if($rows->count() > 10000, 422, 'Suzi filtere na najviše 10.000 korisnika.');

        return $csv->respond($request, 'alkus-korisnici.csv', ['Ime', 'Korisničko ime', 'E-mail', 'Uloga'],
            $rows->map(fn ($user) => [
                $user->name, $user->username, $user->email,
                $user->getRole() === User::ROLE_USER ? 'Korisnik' : $user->getRole(),
            ]));
    }

    private function access(): bool
    {
        $viewer = Auth::guard('alkus')->user();
        abort_unless($viewer->canManageAlkusUsers(), 403);

        return array_key_exists('company_id', $viewer->getAttributes())
            && Company::query()->where('slug', Company::ALKUS)->exists();
    }

    private function members()
    {
        return User::query()->whereHas('company', fn ($query) => $query->where('slug', Company::ALKUS));
    }

    private function filteredMembers(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:80', 'role' => 'nullable|string|max:80']);
        $query = $this->members()->orderBy('name')->orderBy('id');
        if (($data['q'] ?? '') !== '') {
            $pattern = '%'.strtr($data['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($search) => $search->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("username LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]));
        }
        if (isset($data['role'])) {
            $query->where('role', $data['role']);
        }

        return $query;
    }
}
