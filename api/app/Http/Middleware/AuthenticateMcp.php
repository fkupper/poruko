<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Mcp\Services\McpTokenService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the MCP endpoint with a dedicated MCP key only.
 *
 * - The key must arrive as an Authorization: Bearer header (never a query string).
 * - It must be a Sanctum personal access token whose only ability is the MCP
 *   ability. Login tokens (ability "*") and 2FA challenge tokens are refused, so a
 *   leaked browser token cannot drive the agent surface. MCP keys in turn cannot
 *   reach the REST API, whose routes require "ability:*".
 * - Expired keys are refused.
 */
final class AuthenticateMcp
{
    public function __construct(
        private readonly McpTokenService $tokens,
    ) {}

    /**
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();

        if (!is_string($plainTextToken) || $plainTextToken === '') {
            abort(Response::HTTP_UNAUTHORIZED, 'Authentication is required.');
        }

        $accessToken = PersonalAccessToken::findToken($plainTextToken);

        if (!$accessToken instanceof PersonalAccessToken) {
            abort(Response::HTTP_UNAUTHORIZED, 'Authentication is required.');
        }

        if ($accessToken->expires_at !== null && $accessToken->expires_at->isPast()) {
            abort(Response::HTTP_UNAUTHORIZED, 'This MCP key has expired.');
        }

        if (!$this->tokens->isMcpToken($accessToken)) {
            abort(Response::HTTP_FORBIDDEN, 'Use a dedicated MCP key. Login tokens cannot access MCP.');
        }

        $user = $accessToken->tokenable;

        if (!$user instanceof User) {
            abort(Response::HTTP_UNAUTHORIZED, 'Authentication is required.');
        }

        $user->withAccessToken($accessToken);
        $accessToken->forceFill(['last_used_at' => now()])->save();

        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);

        return $next($request);
    }
}
