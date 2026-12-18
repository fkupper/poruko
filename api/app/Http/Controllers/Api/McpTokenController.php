<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMcpTokenRequest;
use App\Http\Resources\McpTokenResource;
use App\Models\User;
use App\Modules\Mcp\Services\McpTokenService;
use Illuminate\Http\JsonResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class McpTokenController extends Controller
{
    public function __construct(
        private readonly McpTokenService $tokens
    ) {}

    public function index(): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        return McpTokenResource::collection($this->tokens->listFor($user))
            ->additional([
                'meta' => [
                    'mcp_url' => $this->tokens->endpointUrl(),
                    'authorization_header' => 'Authorization',
                    'max_active_keys' => McpTokenService::MAX_ACTIVE_KEYS_PER_USER,
                ],
            ])
            ->response();
    }

    public function store(StoreMcpTokenRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($this->tokens->activeCountFor($user) >= McpTokenService::MAX_ACTIVE_KEYS_PER_USER) {
            return response()->json([
                'message' => sprintf(
                    'You can have at most %d active MCP keys. Revoke one before creating another.',
                    McpTokenService::MAX_ACTIVE_KEYS_PER_USER,
                ),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $accessToken = $this->tokens->create(
            $user,
            (string) $request->validated('name'),
            (int) ($request->validated('expires_in_days') ?? McpTokenService::DEFAULT_EXPIRES_IN_DAYS),
        );
        $plainTextToken = $accessToken->plainTextToken;

        return McpTokenResource::make($accessToken->accessToken)
            ->additional([
                'meta' => [
                    'token' => $plainTextToken,
                    'mcp_url' => $this->tokens->endpointUrl(),
                    'authorization_header' => 'Authorization',
                    'client_config' => $this->tokens->clientConfig($plainTextToken),
                ],
            ])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function destroy(PersonalAccessToken $mcpToken): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        if (!$this->tokens->belongsTo($user, $mcpToken)) {
            throw new NotFoundHttpException('MCP key not found.');
        }

        $mcpToken->delete();

        return response()->json([
            'message' => 'MCP key revoked.',
        ]);
    }
}
