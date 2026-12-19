<?php

namespace App\Http\Middleware;

use App\Enums\McpOperation;
use App\Models\Ledger;
use App\Models\User;
use App\Modules\Mcp\Actions\LogMcpActionAction;
use App\Modules\Mcp\Data\LogMcpActionData;
use App\Modules\Mcp\Exceptions\McpAuthorizationException;
use App\Modules\Mcp\Services\McpCapabilityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Server-side gate for browser (WebMCP) agent calls.
 *
 * The web app's WebMCP tools tag their requests with X-Poruko-Agent: webmcp. For those
 * requests this middleware:
 * - allows only the routes the browser tools need (anything else is refused),
 * - enforces the same per-space MCP flags as the MCP server (enabled, read, write),
 * - limits financial-profile reads to the signed-in user, and
 * - records the call in the MCP action log.
 *
 * Requests without the header are ordinary app requests and pass through untouched.
 */
final class GateWebMcpAgent
{
    public const HEADER = 'X-Poruko-Agent';

    public const TOOL_HEADER = 'X-Poruko-Agent-Tool';

    public const AGENT = 'webmcp';

    /**
     * Route name => MCP operation class the call belongs to.
     *
     * @var array<string, McpOperation>
     */
    private const ALLOWED_ROUTES = [
        'ledgers.accounts.index' => McpOperation::Read,
        'ledgers.transactions.index' => McpOperation::Read,
        'ledgers.transactions.show' => McpOperation::Read,
        'ledgers.pending-transactions.index' => McpOperation::Read,
        'ledgers.recurring-transactions.index' => McpOperation::Read,
        'ledgers.users.financial-profile.show' => McpOperation::Read,
        'ledgers.settlements.preview' => McpOperation::Read,
        'ledgers.mcp-action-logs.index' => McpOperation::Read,
        'ledgers.pending-transactions.store' => McpOperation::Write,
    ];

    public function __construct(
        private readonly McpCapabilityService $capabilities,
        private readonly LogMcpActionAction $logAction,
    ) {}

    public static function isAgentRequest(Request $request): bool
    {
        return $request->headers->get(self::HEADER) === self::AGENT;
    }

    /**
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!self::isAgentRequest($request)) {
            return $next($request);
        }

        $user = $request->user();
        $ledger = $request->route('ledger');

        if (!$user instanceof User || !$ledger instanceof Ledger) {
            abort(Response::HTTP_FORBIDDEN, 'Browser agent calls must target a space.');
        }

        $startedAt = microtime(true);
        $routeName = (string) $request->route()?->getName();
        $operation = self::ALLOWED_ROUTES[$routeName] ?? McpOperation::Destructive;
        $status = 'denied';
        $response = null;

        try {
            if (!array_key_exists($routeName, self::ALLOWED_ROUTES)) {
                throw new McpAuthorizationException('Browser agents cannot use this endpoint.');
            }

            $this->capabilities->assert($user, $ledger, $operation);
            $this->assertOwnFinancialProfile($request, $user, $routeName);

            $response = $next($request);
            $status = $this->statusFor($response);

            return $response;
        } catch (McpAuthorizationException $exception) {
            abort(Response::HTTP_FORBIDDEN, $exception->getMessage());
        } finally {
            try {
                $this->logAction->execute(new LogMcpActionData(
                    user: $user,
                    ledgerId: $ledger->id,
                    toolName: $this->toolName($request),
                    operation: $operation,
                    payload: $this->payload($request),
                    status: $status,
                    durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                ));
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function assertOwnFinancialProfile(Request $request, User $user, string $routeName): void
    {
        if ($routeName !== 'ledgers.users.financial-profile.show') {
            return;
        }

        $target = $request->route('user');
        $targetId = $target instanceof User ? $target->id : (int) $target;

        if ($targetId !== $user->id) {
            throw new McpAuthorizationException('Browser agents can only read your own financial profile.');
        }
    }

    private function statusFor(Response $response): string
    {
        $code = $response->getStatusCode();

        return match (true) {
            $code < 400 => 'ok',
            $code === Response::HTTP_FORBIDDEN, $code === Response::HTTP_UNAUTHORIZED => 'denied',
            $code === Response::HTTP_NOT_FOUND => 'not_found',
            $code === Response::HTTP_UNPROCESSABLE_ENTITY => 'invalid',
            default => 'error',
        };
    }

    private function toolName(Request $request): string
    {
        $tool = (string) $request->headers->get(self::TOOL_HEADER, '');

        if (preg_match('/^[a-z0-9._-]{1,64}$/', $tool) !== 1) {
            $tool = 'unknown';
        }

        return 'webmcp:' . $tool;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        /** @var array<string, mixed> $query */
        $query = $request->query();
        /** @var array<string, mixed> $body */
        $body = $request->json()->all();

        return [...$query, ...$body];
    }
}
