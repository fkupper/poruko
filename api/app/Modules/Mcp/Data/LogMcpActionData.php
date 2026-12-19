<?php

namespace App\Modules\Mcp\Data;

use App\Enums\McpOperation;
use App\Models\User;

/**
 * One agent tool call to write to the MCP action log. The payload is redacted before it is stored.
 */
final readonly class LogMcpActionData
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public User $user,
        public ?int $ledgerId,
        public string $toolName,
        public McpOperation $operation,
        public array $payload,
        public string $status,
        public int $durationMs,
    ) {}
}
