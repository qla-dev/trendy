<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Alkus\PantheonInvoices;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SessionController extends Controller
{
    public function show(Request $request)
    {
        $user = Auth::guard('alkus')->user();

        return $this->session($request, $user?->canAccessApplication('alkus') ? $user : null);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $limiter = new RateLimiter(Cache::store('file'));
        $key = 'alkus:login:'.hash('sha256', $request->ip());
        if ($limiter->tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Previše pokušaja. Pokušajte ponovo za jednu minutu.'], 429);
        }

        $limiter->hit($key, 60);
        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $guard = Auth::guard('alkus');
        $authenticated = $guard->attemptWhen(
            [$field => $data['login'], 'password' => $data['password']],
            fn (User $user) => $user->canAccessApplication('alkus'),
        );

        if (!$authenticated) {
            return response()->json(['message' => 'Prijava nije uspjela. Provjerite podatke i pristup aplikaciji.'], 401);
        }

        $request->session()->regenerate();

        return $this->session($request, $guard->user());
    }

    public function destroy(Request $request)
    {
        Auth::guard('alkus')->logoutCurrentDevice();
        $request->session()->regenerate(true);

        return $this->session($request, null);
    }

    private function session(Request $request, ?User $user)
    {
        return response()->json([
            'user' => $user ? [
                'name' => $user->name,
                'canManageUsers' => $user->canManageAlkusUsers(),
                'canEdit' => $this->canEdit(),
            ] : null,
            'csrfToken' => $request->session()->token(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Whether Pantheon writes (create/edit of suppliers and articles) are available, i.e. the
     * Alkus connection points at the test clone. Known at session time so the UI need not wait
     * for a list to load before showing the add/edit controls.
     */
    private function canEdit(): bool
    {
        try {
            return app(PantheonInvoices::class)->canModify();
        } catch (Throwable) {
            return false;
        }
    }
}
