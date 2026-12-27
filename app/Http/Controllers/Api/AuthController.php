<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Identity\AccountService;
use App\Services\Identity\AuthService;
use App\Services\Identity\PasswordService;
use App\Services\Identity\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(private AuthService $auth, private SessionService $sessions) {}

    public function register(Request $request, AccountService $accounts): JsonResponse
    {
        $user = $accounts->register($request->all(), $request->ip());

        return $this->challenge($this->auth->sendLoginCode($user));
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
            'device_token' => ['nullable', 'string', 'max:100'],
        ]);
        $result = $this->auth->login($data['login'], $data['password'], $data['device_token'] ?? null, $request->ip());

        return $result->challengeId
            ? $this->challenge($result->challengeId)
            : $this->token($result->user, $data['device_name']);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:40'],
            'code' => ['required', 'digits:6'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $user = $this->auth->verifyLoginCode($data['challenge_id'], $data['code']);

        // L'application garde device_token : le code ne sera plus demandé sur cet appareil.
        return $this->token($user, $data['device_name'], ['device_token' => $this->sessions->trustDevice($user)]);
    }

    public function forgotPassword(Request $request, PasswordService $passwords): JsonResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:255']]);

        return $this->challenge($passwords->requestReset($data['login'], $request->ip()));
    }

    public function resetPassword(Request $request, PasswordService $passwords): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:40'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $user = $passwords->reset($data['challenge_id'], $data['code'], $data['password']);

        return $this->token($user, $data['device_name'], ['device_token' => $this->sessions->trustDevice($user)]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();
        $response = $this->token($request->user(), $current->name);
        $current->delete();

        return $response;
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    private function challenge(string $id): JsonResponse
    {
        return response()->json(['code_required' => true, 'challenge_id' => $id], 202);
    }

    /** @param array<string, string> $extra */
    private function token(User $user, string $deviceName, array $extra = []): JsonResponse
    {
        $token = $this->sessions->issueToken($user, $deviceName);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at->toIso8601String(),
            ...$extra,
            'user' => new UserResource($user),
        ]);
    }
}
