<?php

namespace App\Modules\Mcp\Actions;

use App\Models\McpActionLog;
use App\Models\User;
use App\Modules\Mcp\Data\LogMcpActionData;
use Laravel\Sanctum\PersonalAccessToken;

final class LogMcpActionAction
{
    public function execute(LogMcpActionData $data): McpActionLog
    {
        return McpActionLog::query()->create([
            'user_id' => $data->user->id,
            'ledger_id' => $data->ledgerId,
            'access_token_id' => $this->accessTokenId($data->user),
            'tool_name' => $data->toolName,
            'operation' => $data->operation->value,
            'request_payload' => $this->redact($data->payload),
            'response_status' => $data->status,
            'duration_ms' => max(0, $data->durationMs),
            'created_at' => now(),
        ]);
    }

    private function accessTokenId(User $user): ?int
    {
        // Null when the tool runs without a key (for example in tests via actingAs()).
        /** @var mixed $token */
        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken ? (int) $token->getKey() : null;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function redact(array $payload): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            $name = mb_strtolower((string) $key);

            if (preg_match('/token|password|secret|authorization|cookie/i', $name) === 1) {
                $redacted[$key] = '[redacted]';

                continue;
            }

            if (is_array($value)) {
                /** @var array<string, mixed> $nested */
                $nested = $value;
                $redacted[$key] = $this->redact($nested);

                continue;
            }

            $redacted[$key] = $value;
        }

        return $redacted;
    }
}
