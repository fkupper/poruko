<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\TwoFactorChallengeRequest;
use App\Http\Requests\UpdateAppearanceRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Modules\Auth\Actions\LoginUserAction;
use App\Modules\Auth\Actions\RegisterUserAction;
use App\Modules\Auth\Data\LoginUserData;
use App\Modules\Auth\Data\RegisterUserData;
use App\Modules\Auth\Services\WebSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUserAction $action, WebSessionService $session): JsonResponse
    {
        $session->requireWebApp($request);

        /** @var array{name: string, email: string, password: string} $data */
        $data = $request->validated();
        $user = $action->execute(RegisterUserData::fromArray($data));
        $session->login($request, $user);

        return response()->json([
            'user' => UserResource::make($user),
        ], Response::HTTP_CREATED);
    }

    public function login(LoginRequest $request, LoginUserAction $action, WebSessionService $session): JsonResponse
    {
        $session->requireWebApp($request);

        /** @var array{email: string, password: string} $credentials */
        $credentials = $request->validated();
        $result = $action->execute(LoginUserData::fromArray($credentials));

        if ($result === null) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($result['two_factor']) {
            // Password is right, but the user is not signed in until the code is verified.
            $session->startTwoFactor($request, $result['user']);

            return response()->json([
                'two_factor' => true,
            ]);
        }

        $session->login($request, $result['user']);

        return response()->json([
            'user' => UserResource::make($result['user']),
            'two_factor' => false,
        ]);
    }

    public function challenge(TwoFactorChallengeRequest $request, WebSessionService $session): JsonResponse
    {
        $user = $session->pendingTwoFactorUser($request);

        if (!$user instanceof User) {
            return response()->json([
                'message' => 'Your sign-in has expired. Please sign in again.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $valid = false;

        $engine = app(TwoFactorAuthenticationProvider::class);

        if ($code = $request->input('code')) {
            $valid = $engine->verify(decrypt($user->two_factor_secret), $code);
        } elseif ($recoveryCode = $request->input('recovery_code')) {
            /** @var list<string> $recoveryCodes */
            $recoveryCodes = json_decode(decrypt($user->two_factor_recovery_codes), true) ?? [];

            $matchedIndex = null;

            foreach ($recoveryCodes as $index => $storedCode) {
                if (hash_equals((string) $storedCode, (string) $recoveryCode)) {
                    $matchedIndex = $index;
                    break;
                }
            }

            $valid = $matchedIndex !== null;

            if ($valid) {
                unset($recoveryCodes[$matchedIndex]);
                $user->forceFill([
                    'two_factor_recovery_codes' => encrypt(json_encode(array_values($recoveryCodes))),
                ])->save();
            }
        }

        if (!$valid) {
            return response()->json(['message' => 'The provided two factor authentication code was invalid.'], 422);
        }

        $session->login($request, $user);

        return response()->json([
            'user' => UserResource::make($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => UserResource::make($request->user()),
        ]);
    }

    public function updateAppearance(UpdateAppearanceRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{theme: string, color_mode: string} $data */
        $data = $request->validated();

        $user->fill($data)->save();

        return response()->json([
            'user' => UserResource::make($user->refresh()),
        ]);
    }

    public function logout(Request $request, WebSessionService $session): JsonResponse
    {
        $session->logout($request);

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}
