<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AppleReviewDatabase;
use App\Models\User;
use App\Services\AppleAuthorization;
use App\Support\ApiResponse;
use App\Support\UserDeviceHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Token auth for the eNalog mobile app: email/password, Google and Apple. Ported from the ABC
 * Doctors backend and adapted to the eNalog `users` table (MySQL hosting DB, never Pantheon).
 *
 * Tokens are Sanctum personal-access tokens ("mobile", 30-day expiry). The web UI keeps using the
 * session guard (auth:web) untouched — this lives beside it, under auth:sanctum.
 */
class AuthController extends Controller
{
    public function __construct(private AppleAuthorization $appleAuthorization) {}

    public function login(Request $r)
    {
        // Keep the original email field working for installed clients and the web login.
        $r->merge(['login' => $r->input('login') ?? $r->input('email') ?? $r->input('username')]);
        $d = $r->validate(['login' => 'required|string|max:255', 'password' => 'required|string']);
        $identifier = trim($d['login']);
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $u = User::where($field, $identifier)->first();
        $review = $u?->isAppleReviewer() && $u->getRole() === User::ROLE_USER && $field === 'username';
        if (! $u || ! $u->password || ! Hash::check($d['password'], $u->password) || (! $review && ! $this->canSignIn($u))) {
            throw ValidationException::withMessages(['login' => 'Provjeri e-mail ili korisničko ime i lozinku.']);
        }

        if ($review) {
            return app(AppleReviewDatabase::class)->withClone(fn () => ApiResponse::ok([
                'user' => $u->only('id', 'name', 'email'),
                'token' => $u->createToken(AppleReviewDatabase::ABILITY, [AppleReviewDatabase::ABILITY], now()->addDays(30))->plainTextToken,
            ], '', ['test' => true]));
        }

        $token = $u->createToken('mobile', ['*'], now()->addDays(30))->plainTextToken;
        app(UserDeviceHistory::class)->recordMobile($r, $u);

        return ApiResponse::ok([
            'user' => $u->only('id', 'name', 'email'),
            'token' => $token,
        ]);
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()?->delete();

        return ApiResponse::ok(null);
    }

    public function me(Request $r)
    {
        $u = $r->user();

        return ApiResponse::ok([
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role,
            'sign_in_methods' => array_values(array_filter([
                $u->google_id ? ['provider' => 'google', 'email' => $u->email] : null,
                $u->apple_id ? ['provider' => 'apple', 'email' => $u->email] : null,
            ])),
        ]);
    }

    public function updateProfile(Request $r)
    {
        $d = $r->validate(['name' => 'sometimes|string|max:100']);
        $r->user()->update($d);

        return $this->me($r);
    }

    public function linkProfileMethod(Request $request, string $provider)
    {
        $user = $request->user('web');
        abort_unless($user->isEnalogSuperadmin() && $this->canSignIn($user), 403);
        abort_unless($user->getConnection()->getSchemaBuilder()->hasColumn($user->getTable(), $provider.'_id'), 503,
            'Ova baza nema podršku za povezane račune.');
        $clientId = config("services.{$provider}.web_client_id");
        abort_unless(is_string($clientId) && $clientId !== '', 503, 'Povezivanje na webu još nije konfigurirano.');
        $challenge = $request->session()->get('profile.social_challenge');
        abort_unless(($challenge['user'] ?? null) === $user->getKey() && ($challenge['expires'] ?? 0) >= time(),
            419, 'Osvježite profil i pokušajte ponovo.');

        $input = $request->validate(['identity_token' => 'required|string|max:8192']);
        $token = $input['identity_token'];
        $payload = $provider === 'google'
            ? $this->verifyGoogleIdToken($token, $clientId)
            : $this->verifyAppleIdentityToken($token, $clientId);
        // Read the nonce only after the provider token has been verified.
        $claims = explode('.', $token)[1] ?? '';
        $identity = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);
        abort_unless(is_string($identity['nonce'] ?? null) && hash_equals($challenge['nonce'], $identity['nonce']),
            401, 'Potvrda povezivanja nije valjana. Osvježite profil i pokušajte ponovo.');

        $this->attachProfileIdentity($user, $provider, $payload['sub']);
        $request->session()->forget('profile.social_challenge');

        return ApiResponse::ok(['linked' => true]);
    }

    private function attachProfileIdentity(User $user, string $provider, string $subject): void
    {
        $key = $provider.'_id';
        try {
            $user->getConnection()->transaction(function () use ($user, $key, $subject) {
                $account = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());
                abort_if($account->{$key} && $account->{$key} !== $subject, 409, 'Račun je već povezan s drugim identitetom.');
                abort_if($user->newQuery()->where($key, $subject)->whereKeyNot($user->getKey())->exists(),
                    409, 'Ovaj račun je već povezan s drugim eNalog korisnikom.');
                $account->update([$key => $subject]);
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            if ($user->newQuery()->where($key, $subject)->whereKeyNot($user->getKey())->exists()) {
                abort(409, 'Ovaj račun je već povezan s drugim eNalog korisnikom.');
            }
            throw $exception;
        }
    }

    public function linkMethod(Request $r, string $provider)
    {
        abort_unless(in_array($provider, ['google', 'apple'], true), 404);

        $u = $r->user();
        $providerKey = $provider.'_id';

        if ($u->{$providerKey}) {
            return ApiResponse::fail("$provider je već povezan.", [], 409);
        }

        if ($provider === 'google') {
            $r->validate(['id_token' => 'required_without:access_token|string', 'access_token' => 'required_without:id_token|string']);
            $payload = $r->id_token ? $this->verifyGoogleIdToken($r->id_token) : $this->verifyGoogleAccessToken($r->access_token);
            $existingUser = User::where('google_id', $payload['sub'])->where('id', '!=', $u->id)->first();
            if ($existingUser) {
                return ApiResponse::fail('Ovaj Google račun je povezan s drugim korisnikom.', [], 409);
            }
            $u->update(['google_id' => $payload['sub']]);
        } else {
            $r->validate(['identity_token' => 'required|string', 'authorization_code' => 'nullable|string|max:2048']);
            $payload = $this->verifyAppleIdentityToken($r->identity_token);
            $existingUser = User::where('apple_id', $payload['sub'])->where('id', '!=', $u->id)->first();
            if ($existingUser) {
                return ApiResponse::fail('Ovaj Apple račun je povezan s drugim korisnikom.', [], 409);
            }
            $u->update(['apple_id' => $payload['sub']]);
            $this->storeAppleAuthorization($u, $r->input('authorization_code'), $payload);
        }

        return $this->me($r);
    }

    public function unlinkMethod(Request $r, string $provider)
    {
        abort_unless(in_array($provider, ['google', 'apple'], true), 404);

        $u = $r->user();
        $providerKey = $provider.'_id';

        if (! $u->{$providerKey}) {
            return ApiResponse::fail("$provider nije povezan.", [], 409);
        }

        $otherProvider = $provider === 'google' ? 'apple_id' : 'google_id';
        if (! $u->{$otherProvider} && ! $u->password) {
            return ApiResponse::fail('Ne možete ukloniti svoj jedini način prijave.', [], 422);
        }

        if ($provider === 'apple' && $u->apple_refresh_token) {
            $this->appleAuthorization->revoke($u->apple_refresh_token);
            $u->forceFill(['apple_refresh_token' => null]);
        }
        $u->update([$providerKey => null]);

        return $this->me($r);
    }

    // ── Google ───────────────────────────────────────────────────────────

    public function google(Request $r)
    {
        $r->validate([
            'id_token' => 'required_without:access_token|string',
            'access_token' => 'required_without:id_token|string',
        ]);

        $payload = $r->id_token
            ? $this->verifyGoogleIdToken($r->id_token)
            : $this->verifyGoogleAccessToken($r->access_token);

        return $this->authenticateSocial($r, 'google_id', $payload['sub'], $payload['email']);
    }

    private function verifyGoogleIdToken(string $idToken, ?string $clientId = null): array
    {
        $res = Http::get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $idToken]);
        if ($res->failed()) {
            abort(401, 'Nevažeći Google ID token.');
        }

        $data = $res->json();
        $clientIds = $clientId === null ? config('services.google.client_ids', []) : [$clientId];
        if (! in_array($data['aud'] ?? '', $clientIds, true)) {
            abort(401, 'Google token audience mismatch.');
        }
        if (empty($data['email_verified']) || $data['email_verified'] === 'false') {
            abort(401, 'Google email nije verifikovan.');
        }
        if (($data['exp'] ?? 0) < time()) {
            abort(401, 'Google token je istekao.');
        }

        return ['sub' => $data['sub'], 'email' => $data['email'], 'name' => $data['name'] ?? null];
    }

    private function verifyGoogleAccessToken(string $accessToken): array
    {
        $tokenInfo = Http::get('https://oauth2.googleapis.com/tokeninfo', ['access_token' => $accessToken]);
        if ($tokenInfo->failed()) {
            abort(401, 'Nevažeći Google access token.');
        }

        $info = $tokenInfo->json();
        $clientIds = config('services.google.client_ids', []);
        if (! in_array($info['aud'] ?? '', $clientIds, true)) {
            abort(401, 'Google token audience mismatch.');
        }
        if (($info['exp'] ?? 0) < time()) {
            abort(401, 'Google token je istekao.');
        }

        $userInfo = Http::withToken($accessToken)->get('https://openidconnect.googleapis.com/v1/userinfo');
        if ($userInfo->failed()) {
            abort(401, 'Neuspješno dohvaćanje Google profila.');
        }

        $profile = $userInfo->json();
        abort_unless(filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN), 401);

        return ['sub' => $profile['sub'], 'email' => $profile['email'], 'name' => $profile['name'] ?? null];
    }

    // ── Apple ────────────────────────────────────────────────────────────

    public function apple(Request $r)
    {
        $r->validate([
            'identity_token' => 'required|string',
            'authorization_code' => 'nullable|string|max:2048',
            'full_name' => 'nullable|string',
        ]);

        $payload = $this->verifyAppleIdentityToken($r->identity_token);

        return $this->authenticateSocial($r, 'apple_id', $payload['sub'], $payload['email'] ?? null,
            fn (User $user) => $this->storeAppleAuthorization($user, $r->input('authorization_code'), $payload));
    }

    private function storeAppleAuthorization(User $user, ?string $code, array $payload): void
    {
        $token = $this->appleAuthorization->exchange($code, $payload['sub'], $payload['aud']);
        if ($token !== null) {
            $user->forceFill(['apple_refresh_token' => $token])->save();
        }
    }

    private function verifyAppleIdentityToken(string $jwt, ?string $clientId = null): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            abort(401, 'Neispravan Apple identity token.');
        }

        $header = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true);
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        $signature = base64_decode(strtr($parts[2], '-_', '+/'));

        if (! $header || ! $payload || ! $signature) {
            abort(401, 'Apple identity token se ne može dekodirati.');
        }

        // Fetch Apple's public keys and find the one that signed this token.
        $jwks = Http::get('https://appleid.apple.com/auth/keys')->json();
        $key = collect($jwks['keys'] ?? [])->firstWhere('kid', $header['kid'] ?? '');
        if (! $key) {
            abort(401, 'Apple ključ za potpis nije pronađen.');
        }

        $pem = $this->jwkToPem($key);
        $data = $parts[0].'.'.$parts[1];
        if (openssl_verify($data, $signature, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            abort(401, 'Apple potpis nije valjan.');
        }

        if (($payload['iss'] ?? '') !== 'https://appleid.apple.com') {
            abort(401, 'Apple token issuer mismatch.');
        }
        $clientIds = $clientId === null ? config('services.apple.client_ids', []) : [$clientId];
        if (! in_array($payload['aud'] ?? '', $clientIds, true)) {
            abort(401, 'Apple token audience mismatch.');
        }
        if (($payload['exp'] ?? 0) < time()) {
            abort(401, 'Apple token je istekao.');
        }

        return [
            'sub' => $payload['sub'],
            'email' => filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN) ? ($payload['email'] ?? null) : null,
            'aud' => (string) ($payload['aud'] ?? ''),
        ];
    }

    private function jwkToPem(array $jwk): string
    {
        $modulus = base64_decode(strtr($jwk['n'], '-_', '+/'));
        $exponent = base64_decode(strtr($jwk['e'], '-_', '+/'));
        $expLen = strlen($exponent);

        $modulus = ltrim($modulus, "\x00");
        if (ord($modulus[0]) > 0x7f) {
            $modulus = "\x00".$modulus;
        }

        $encMod = $this->asn1Length(strlen($modulus)).$modulus;
        $encExp = $this->asn1Length($expLen).$exponent;

        $seq = "\x02".$encMod."\x02".$encExp;
        $seq = "\x30".$this->asn1Length(strlen($seq)).$seq;

        $bitString = "\x00".$seq;
        $bitString = "\x03".$this->asn1Length(strlen($bitString)).$bitString;

        $oid = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $der = "\x30".$this->asn1Length(strlen($oid) + strlen($bitString)).$oid.$bitString;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function asn1Length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $temp = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($temp)).$temp;
    }

    // ── Shared social auth ───────────────────────────────────────────────

    private function canSignIn(User $user): bool
    {
        return $user->canAccessApplication('enalog') && $user->getRole() !== User::ROLE_SUPPLIER;
    }

    private function authenticateSocial(Request $request, string $providerKey, string $providerId, ?string $email, ?\Closure $onAuthenticated = null)
    {
        $user = User::where($providerKey, $providerId)->first();

        if (! $user && $email) {
            $user = User::where('email', $email)->first();
        }
        // Business data belongs to provisioned eNalog accounts only.
        if (! $user || ! $this->canSignIn($user)) {
            return ApiResponse::fail('Za prijavu je potreban postojeći eNalog račun.', [], 403);
        }
        if ($user->{$providerKey} && $user->{$providerKey} !== $providerId) {
            return ApiResponse::fail('Ovaj email je povezan s drugim identitetom za prijavu.', [], 409);
        }

        if (! $user->{$providerKey}) {
            $user->update([$providerKey => $providerId]);
        }
        if (! $user->email_verified_at) {
            $user->update(['email_verified_at' => now()]);
        }

        $onAuthenticated?->__invoke($user);

        $token = $user->createToken('mobile', ['*'], now()->addDays(30))->plainTextToken;
        app(UserDeviceHistory::class)->recordMobile($request, $user);

        return ApiResponse::ok([
            'user' => $user->only('id', 'name', 'email'),
            'token' => $token,
            'is_new_user' => false,
        ]);
    }
}
