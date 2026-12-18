<?php

namespace App\Modules\Mcp\Services;

use App\Enums\McpTokenAbility;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

final class McpTokenService
{
    public const DEFAULT_EXPIRES_IN_DAYS = 90;

    public const MAX_EXPIRES_IN_DAYS = 365;

    public const MAX_ACTIVE_KEYS_PER_USER = 10;

    public function endpointUrl(): string
    {
        return url('/mcp/poruko');
    }

    /**
     * @return Collection<int, PersonalAccessToken>
     */
    public function listFor(User $user): Collection
    {
        return $user->tokens()
            ->orderByDesc('id')
            ->get()
            ->filter(fn (PersonalAccessToken $token): bool => $this->isMcpToken($token))
            ->values();
    }

    public function activeCountFor(User $user): int
    {
        return $this->listFor($user)
            ->filter(fn (PersonalAccessToken $token): bool => $token->expires_at === null || $token->expires_at->isFuture())
            ->count();
    }

    public function create(User $user, string $name, int $expiresInDays = self::DEFAULT_EXPIRES_IN_DAYS): NewAccessToken
    {
        $days = max(1, min(self::MAX_EXPIRES_IN_DAYS, $expiresInDays));

        return $user->createToken($name, [McpTokenAbility::Mcp->value], now()->addDays($days));
    }

    /**
     * An MCP key carries exactly one ability: "mcp". Anything broader (for example the
     * "*" ability on login tokens) is not an MCP key.
     */
    public function isMcpToken(PersonalAccessToken $token): bool
    {
        $abilities = $token->abilities;

        return is_array($abilities)
            && array_values($abilities) === [McpTokenAbility::Mcp->value];
    }

    public function belongsTo(User $user, PersonalAccessToken $token): bool
    {
        return $token->tokenable_type === $user->getMorphClass()
            && (int) $token->tokenable_id === (int) $user->id
            && $this->isMcpToken($token);
    }

    /**
     * @return array<string, mixed>
     */
    public function clientConfig(string $plainTextToken): array
    {
        $url = $this->endpointUrl();
        $authorization = 'Bearer ' . $plainTextToken;

        return [
            'url' => $url,
            'headers' => [
                'Authorization' => $authorization,
            ],
            'cursor' => [
                'mcpServers' => [
                    'poruko' => [
                        'url' => $url,
                        'headers' => [
                            'Authorization' => $authorization,
                        ],
                    ],
                ],
            ],
            'claude' => [
                'mcpServers' => [
                    'poruko' => [
                        'type' => 'http',
                        'url' => $url,
                        'headers' => [
                            'Authorization' => $authorization,
                        ],
                    ],
                ],
            ],
        ];
    }
}
