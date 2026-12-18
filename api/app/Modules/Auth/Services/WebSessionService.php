<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Cookie-based sign-in for the Poruko web app.
 *
 * The web app never receives a bearer token: the session lives in an HttpOnly cookie
 * that page scripts cannot read. Personal access tokens remain only for MCP keys.
 */
final class WebSessionService
{
    /** Seconds a password-verified login may wait for its two-factor code. */
    public const PENDING_TWO_FACTOR_TTL = 300;

    private const PENDING_ID = 'login.id';

    private const PENDING_AT = 'login.at';

    public function login(Request $request, User $user): void
    {
        $this->requireWebApp($request);

        Auth::guard('web')->login($user, remember: true);
        $request->session()->forget([self::PENDING_ID, self::PENDING_AT]);
        $request->session()->regenerate();
    }

    /**
     * Remember a password-verified user until the two-factor challenge succeeds.
     * The user is not signed in yet.
     */
    public function startTwoFactor(Request $request, User $user): void
    {
        $this->requireWebApp($request);

        $request->session()->regenerate();
        $request->session()->put([
            self::PENDING_ID => $user->getKey(),
            self::PENDING_AT => now()->getTimestamp(),
        ]);
    }

    public function pendingTwoFactorUser(Request $request): ?User
    {
        if (!$request->hasSession()) {
            return null;
        }

        $id = $request->session()->get(self::PENDING_ID);
        $startedAt = (int) $request->session()->get(self::PENDING_AT, 0);

        if ($id === null || now()->getTimestamp() - $startedAt > self::PENDING_TWO_FACTOR_TTL) {
            $request->session()->forget([self::PENDING_ID, self::PENDING_AT]);

            return null;
        }

        $user = User::query()->find($id);

        return $user instanceof User ? $user : null;
    }

    public function logout(Request $request): void
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Fails early, before anything is created, when the request cannot carry a session
     * (it does not come from the web app's origin).
     */
    public function requireWebApp(Request $request): void
    {
        if (!$request->hasSession()) {
            throw new HttpException(400, 'Sign in from the Poruko web app. Agents should use an MCP key.');
        }
    }
}
